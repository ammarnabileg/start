<?php
/** مركز المؤشرات: مؤشرات سوق المنافسات والعقود، محسوبة من بيانات المنصة نفسها (app/modules/market_index.php) */
$isOwner = is_ws_owner(); $mgr = $isOwner || can('settings.manage'); $meId = (int)(current_user()['id'] ?? 0); $vk = 'mi_views_' . (int)ws('id') . '_' . (int)(current_user()['id'] ?? 0);
// المرشحات كما تُكتب في الرابط: بلا القيم المعتادة
$mxq = function (array $in): array { $in = array_filter($in, 'is_string'); $q = array_filter(mi_filters($in), 'strlen'); if ($q['per'] === '30') unset($q['per']); if ($q['cur'] === 'sar') unset($q['cur']); $v = mi_filters(['co' => $in['vs'] ?? ''])['co']; if ($v !== '' && ($q['co'] ?? '') !== '' && $v !== $q['co']) $q['vs'] = $v; return $q; };

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $J = function ($x, $c = 200) { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); echo json_encode($x, JSON_UNESCAPED_UNICODE); exit; };
    // التحديث يومي بمهمة مجدولة، أو بزر «تحديث». فتح الصفحة لا يسحب إلا إذا فات موعد اليوم
    if (($_POST['action'] ?? '') === 'autopull') {
        if ((defined('DEMO_MODE') && DEMO_MODE) || (tnd_pull_age() ?? PHP_INT_MAX) < 26 * 3600 || !tnd_pull_due('mi_try', 1800)) $J(['ok' => true, 'bg' => false]);
        save_setting('tenders_mi_try_at', gmdate('Y-m-d H:i:s'));
        if (tnd_bg_respond(['ok' => true, 'bg' => true])) { mi_refresh(); exit; }
        $J(['ok' => true, 'bg' => false]);
    }
    if (($_POST['action'] ?? '') === 'stamp') { session_write_close(); $J(['ok' => true, 'st' => mi_shown()]); }
    if (($_POST['action'] ?? '') === 'views') { // عروض محفوظة لهذا المستخدم في هذه الشركة
        $vs = json_decode(in_str($_POST, 'v', 8000), true); $o = []; foreach (array_slice(is_array($vs) ? array_values($vs) : [], 0, 12) as $v) { $n = is_array($v) && is_string($v['n'] ?? null) ? mb_substr(trim($v['n']), 0, 60) : ''; parse_str(is_array($v) && is_string($v['q'] ?? null) ? $v['q'] : '', $q); if ($n !== '') $o[] = ['n' => $n, 'q' => http_build_query($mxq($q))]; }
        save_setting($vk, json_encode($o, JSON_UNESCAPED_UNICODE)); $J(['ok' => true, 'v' => $o]);
    }
    if (($_POST['action'] ?? '') === 'mail_out') { mm_leave($meId); $J(['ok' => true, 'msg' => t('لن يصلك التقرير بعد الآن.')]); }
    if (in_array($_POST['action'] ?? '', ['mail', 'mail_test'], true)) { // التقرير الأسبوعي بالبريد
        if (!$mgr) $J(['ok' => false, 'error' => t('مالكش صلاحية.')], 403);
        if ($_POST['action'] === 'mail') { $er = mm_save($_POST); if ($er !== '') $J(['ok' => false, 'error' => $er], 422); $c = mm_cfg(); log_activity('tenders.market_mail', note($c['on'] ? 'مفعّل' : 'متوقف')); $J(['ok' => true, 'rev' => $c['rev'], 'on' => $c['on'], 'st' => mm_status($c), 'msg' => $c['on'] ? t('حُفظ، وسيصل التقرير كل أسبوع.') : t('حُفظ. التقرير متوقف.')]); }
        $me = (string)(current_user()['email'] ?? ''); $ui = (string)(int)(current_user()['id'] ?? 0); if (throttle_count('mm_test', $ui, 10) >= 5) $J(['ok' => false, 'error' => t('أرسلت تجارب كثيرة. انتظر قليلًا ثم أعد المحاولة.')], 429);
        throttle_hit('mm_test', $ui); sess_pause(); $c = mm_shape(array_filter($_POST, 'is_string')); $m = with_lang($c['lang'], function () use ($c) { return mm_build($c); }); if (!$m) $J(['ok' => false, 'error' => t('لا توجد أرقام لهذا السوق والقطاع بعد.')], 422);
        [$ok, , $er] = mm_send($m, [$me]); $J($ok ? ['ok' => true, 'msg' => t('أُرسلت نسخة تجريبية إلى %s', $me)] : ['ok' => false, 'error' => $er], $ok ? 200 : 502);
    }
    $J(['ok' => false, 'error' => t('غير متاح.')], 400);
}

$reports = mi_reports(); $rk = (string)($_GET['r'] ?? ''); $rep = $reports[$rk] ?? null; // ختم البيانات: تسأل عنه الصفحة بعد زر «تحديث» لتعرف متى وصلت الأرقام الجديدة
$f = mi_filters($rep ? $rep[3] + ['cur' => (string)($_GET['cur'] ?? 'sar')] : array_filter($_GET, 'is_string')); $vs = $rep ? '' : ($mxq($_GET)['vs'] ?? '');
$D = mi_data($f); $S = mi_sectors(); $cur = $f['cur']; $cx = mi_curs()[$cur];
// الأسماء والعناوين بلغة العرض، من الترجمات المحفوظة فقط
$tr = []; if (lang() === 'en') { $x = array_column($D['aw'], 't'); foreach (['cl', 'win'] as $k) $x = array_merge($x, array_column($D['aw'], $k), array_column($D[$k], 'n'), array_column($D['off'][$k] ?? [], 'n')); $tr = tnl_get(array_values(array_unique(array_merge($x, array_column($D['buyAll'], 'n'))))); }
$nm = function (string $s) use ($tr) { return mi_show($s, $tr); };
foreach ($D['aw'] as &$x) foreach (['t', 'cl', 'win'] as $k) $x[$k] = $nm($x[$k]); unset($x); if ($D['max']) foreach (['t', 'cl', 'win'] as $k) $D['max'][$k] = $nm($D['max'][$k]);
// روابط تفتح الصفوف نفسها التي يتكوّن منها الرقم
$ixT = function (array $x = []) use ($f) { return url('tenders', array_filter(array_merge(['ix' => '1', 'co' => $f['co'], 'sec' => $f['sec']], $x), 'strlen')); };
$ixA = function (array $x = []) use ($f) { return url('tender_awards', array_filter(array_merge(['ix' => '1', 'co' => $f['co'], 'sec' => $f['sec'], 'per' => $f['per'], 'from' => $f['from'], 'to' => $f['to']], $x), 'strlen')); };
$rgLabel = mi_date($D['from'], gmdate('Y', $D['from'] * 86400) !== gmdate('Y', $D['to'] * 86400)) . ' - ' . mi_date($D['to'], true);

/* ===== تصدير جدول ===== */
if (isset($_GET['csv'])) {
    $T = in_str($_GET, 'csv', 5); $nm0 = 'market-index-' . implode('-', array_filter([$rk, strtolower($f['co']) ?: ($rk ? '' : 'all-markets'), $f['sec'], $rk ? '' : ($f['per'] === 'q' ? 'quarter' : ($f['per'] === 'all' ? 'all-time' : $f['per'] . 'd')), mi_dstr($D['to'])]));
    $B = []; $cb = 'sum'; $C = function ($c) { return $c === '' ? '' : tnd_country_name($c, false); }; $V = function ($usd) use ($cx) { return $usd > 0 ? round($usd * $cx[2]) : ''; }; $vh = t('قيمة العقود المعلنة (%s)', $cx[0]);
    $w = function (array $r) use (&$B, &$cb) { $B[$cb][] = $r; };
    $w([$rep ? $rep[0] : t('مركز المؤشرات'), $rgLabel, $f['co'] ? $C($f['co']) : t('كل الأسواق'), $f['sec'] ? $S[$f['sec']][0] : t('كل القطاعات')]); $w([]);
    $w([t('المؤشر'), t('القيمة')]); $w([t('منافسات مفتوحة الآن'), $D['open']]); $w([t('تُغلق خلال 7 أيام'), $D['c7']]); if ($D['newOk']) $w([$D['newFrom'] > $D['from'] ? t('جديدة منذ %s', mi_dstr($D['newFrom'])) : t('منافسات جديدة في الفترة'), $D['new']]); if ($D['g'] !== null) $w([t('التغيّر عن الفترة السابقة'), $D['g'] . '%']); $w([$vh, $V($D['val'])]); $w([t('عدد العقود المعلنة'), $D['an']]); if ($D['med']) $w([t('وسيط قيمة العقد'), $V($D['med'])]); $w([]);
    $cb = 'co'; $w([t('الدولة'), t('مفتوحة الآن'), t('تُغلق خلال 7 أيام'), t('جديدة منذ %s', mi_dstr($D['cmn'])), $vh]); foreach ($D['co'] as $k => $c) $w([$C($k), $c['open'], $c['c7'], $c['new'], $V($c['val'])]); $w([]);
    $nh = $D['newFrom'] > $D['from'] ? t('جديدة منذ %s', mi_dstr($D['newFrom'])) : t('جديدة في الفترة');
    $cb = 'sec'; $w([t('القطاع'), t('مفتوحة الآن'), $nh, t('التغيّر'), $vh]); foreach ($D['sec'] as $k => $s) $w([$S[$k][0], $s['open'], $D['newOk'] ? $s['new'] : '', $s['g'] === null ? '' : $s['g'] . '%', $V($s['val'])]); $w([]);
    $cb = 'buy'; if ($D['buyAll']) { $w([t('الجهة'), t('الدولة'), t('مفتوحة الآن'), $nh]); foreach ($D['buyAll'] as $b) $w([$nm($b['n']), $C($b['co']), $b['open'], $D['newOk'] ? $b['new'] : '']); $w([]); }
    $cb = 'top'; foreach (['clAll' => t('أكبر المشترين'), 'winAll' => t('أكبر الفائزين')] as $k => $t1) { if (!$D[$k]) continue; $w([$t1, t('الدولة'), t('عدد العقود المعلنة'), $vh]); foreach ($D[$k] as $x) $w([$nm($x['n']), $C($x['co']), $x['c'], $V($x['v'])]); $w([]); }
    $cb = 'off'; if ($D['off']) { $w([t('الترسيات الرسمية')]); $w([t('ترسيات في الفترة'), $D['off']['n']]); $w([t('إجمالي قيمتها'), $V($D['off']['val'])]); $w([t('وسيط قيمة الترسية'), $D['off']['med'] ? $V($D['off']['med']) : '']); $w([t('شركات فائزة'), $D['off']['winN']]); foreach (['win' => t('الأكثر فوزًا'), 'cl' => t('الجهات الأكثر ترسية')] as $k => $t1) { $w([$t1, t('ترسيات في الفترة')]); foreach ($D['off'][$k] as $x) $w([$nm($x['n']), $x['c']]); } $w([]); }
    $cb = 'aw'; $w([t('العقد'), t('الدولة'), t('الجهة'), t('الفائز'), t('القيمة (%s)', $cx[0]), t('القيمة كما أُعلنت'), t('ملاحظة'), t('التاريخ')]); foreach ($D['aw'] as $a) $w([$a['t'], $C($a['co']), $a['cl'], $a['win'], $V($a['usd']), $a['vt'], implode('، ', array_filter([$a['multi'] ? t('عدة عقود') : '', $a['est'] ? t('تقديرية') : '', $a['cond'] ? t('مشروطة') : ''])), $a['d'] ? mi_dstr($a['d']) : '']);
    if ($T === 'x') { // ورقة لكل جدول، والأرقام أرقام
        $nmS = ['sum' => t('ملخص'), 'co' => t('الدول'), 'sec' => t('القطاعات'), 'buy' => t('الجهات'), 'top' => t('أكبر المشترين والفائزين'), 'off' => t('الترسيات الرسمية'), 'aw' => t('العقود')]; $sh = []; foreach ($B as $k => $r) { while ($r && !end($r)) array_pop($r); if (!$r) continue; $r = array_map(fn($x) => array_map(fn($c) => is_float($c) ? (int)round($c) : (is_int($c) ? $c : (string)$c), $x), $r); $hd = $k === 'sum' || $k === 'top' || $k === 'off' ? null : array_shift($r); $w1 = max(array_map('count', $hd ? [$hd] : $r)); $cl = []; for ($i = 0; $i < $w1; $i++) $cl[] = [(string)($hd[$i] ?? ''), $i ? 22 : 44, false, $hd && $r && is_int($r[0][$i] ?? '') ? 'int' : '']; $sh[] = ['name' => $nmS[$k], 'cols' => $cl, 'rows' => $r, 'plain' => !$hd, 'filter' => (bool)$hd]; }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'); header('Content-Disposition: attachment; filename="' . $nm0 . '.xlsx"'); echo vxl_xlsx($sh, lang() !== 'en'); exit;
    }
    $one = isset($B[$T]) && $T !== 'sum'; header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="' . $nm0 . ($one ? '-' . $T : '') . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    // خلية تبدأ بعلامة معادلة تُكتب كنص حتى لا ينفذها Excel
    foreach ($one ? [$B[$T]] : $B as $rows) foreach ($rows as $r) if ($r || !$one) fputcsv($o, array_map(function ($c) { $c = (string)$c; return preg_match('/^[=+@\t]|^-(?!\d+(\.\d+)?%?$)/', $c) ? "'" . $c : $c; }, $r), ',', '"', '');
    fclose($o); exit;
}

$age = tnd_pull_age(); $M = $rep ? ['n' => 0, 'ids' => [], 'sec' => [], 'words' => 0] : mi_match();
$ago = function (?int $s) { if ($s === null) return t('لم تصل بيانات بعد'); if ($s < 3600) return t('قبل %s', mi_n(max(1, intdiv($s, 60)), 'min', true)); if ($s < 86400) return t('قبل %s', mi_n(intdiv($s, 3600), 'hour', true)); return t('قبل %s', mi_n(intdiv($s, 86400), 'day', true)); };
$link = function (array $x) use ($f, $mxq) { return url('market_index', $mxq(array_merge($f, $x)) + array_diff_key(array_filter($x, 'strlen'), $f)); };

/* ===== قطع العرض ===== */
$flag = function (string $c, string $cls = 'mx-fl') { return $c === '' ? '' : tnd_flag_svg($c, $cls); };
$delta = function ($g) { if ($g === null) return ''; $c = $g >= 10 ? 'up' : ($g <= -10 ? 'dn' : 'fl'); return '<span class="mx-d ' . $c . '">' . ui_icon($g > 0 ? 'trend_up' : ($g < 0 ? 'trend_down' : 'chevron-right'), 'w-3.5 h-3.5') . '<bdi dir="ltr">' . ($g > 0 ? '+' : ($g < 0 ? '−' : '')) . abs($g) . '%</bdi></span>'; };
$head = function (string $id, string $t, string $sub, string $side = '') { return '<header class="mx-h"><div><h2 id="' . $id . '-t">' . e($t) . '</h2><p>' . e($sub) . '</p></div>' . $side . '</header>'; };
$empty = function (string $m) { return '<p class="mx-none">' . ui_icon('search', 'w-4 h-4') . e($m) . '</p>'; };
$left = function (?string $dl) { $s = strtotime((string)$dl) - time(); return $s < 86400 ? t('أقل من يوم') : mi_n((int)ceil($s / 86400), 'day'); };

/** أعمدة زمنية: رسم HTML يعمل في الشاشة والطباعة، مع جدول بديل */
$cols = function (array $ser, string $key, callable $fmt, callable $axis, bool $wk, string $name = '') {
    $max = 0; foreach ($ser as $x) $max = max($max, $x['n']); if (!$ser || $max <= 0) return '';
    $p = pow(10, floor(log10($max))); $step = 1; foreach ([.25, .5, 1, 2, 2.5, 5] as $k) if ($max / ($k * $p) <= 4) { $step = $k * $p; break; } if ($key === 'n') $step = max(1, ceil($step)); $top = ceil($max / $step) * $step;
    $n = count($ser); $every = max(1, (int)ceil($n / 7)); $mi = 0; foreach ($ser as $i => $x) if ($x['n'] > $ser[$mi]['n']) $mi = $i;
    $h = '<div class="mx-ch" dir="ltr" tabindex="0" role="group" aria-label="' . e(($name !== '' ? $name . '. ' : '') . t('رسم زمني، استخدم السهمين للتنقل')) . '"><div class="mx-y">'; for ($v = $top; $v >= -1e-9; $v -= $step) $h .= '<span style="bottom:' . round($v / $top * 100, 2) . '%">' . e($axis($v)) . '</span>'; $h .= '</div><div class="mx-pl">';
    for ($v = $top; $v >= -1e-9; $v -= $step) $h .= '<i class="mx-g" style="bottom:' . round($v / $top * 100, 2) . '%"></i>';
    foreach ($ser as $i => $x) { $lb = $x['d'] === $x['e'] ? mi_date($x['d']) : mi_date($x['d']) . ' - ' . mi_date($x['e']); if (!empty($x['p'])) $lb .= ' · ' . t('أسبوع غير مكتمل'); $h .= '<div class="mx-c' . (!empty($x['p']) ? ' part' : '') . '" data-l="' . e($lb) . '" data-v="' . e($fmt($x['n'])) . '"><b style="height:' . round($x['n'] / $top * 100, 2) . '%"' . ($x['n'] > 0 ? '' : ' class="z"') . '></b>' . ($i === $mi ? '<em' . ($i > $n * .9 ? ' class="e"' : '') . ' style="bottom:' . round($x['n'] / $top * 100, 2) . '%">' . e($axis($x['n'])) . '</em>' : '') . ($i % $every === 0 ? '<small' . (intdiv($i, $every) % 2 ? ' class="o"' : '') . '>' . e(mi_date($x['d'])) . '</small>' : '') . '</div>'; }
    $h .= '</div></div><details class="mx-tb"><summary>' . e(t('عرض كجدول')) . '</summary><div><table data-no-search><thead><tr><th scope="col">' . e($wk ? t('الأسبوع') : t('اليوم')) . '</th><th scope="col">' . e($key === 'n' ? t('العدد') : t('القيمة')) . '</th></tr></thead><tbody>';
    foreach ($ser as $x) $h .= '<tr><td>' . e($x['d'] === $x['e'] ? mi_date($x['d']) : mi_date($x['d']) . ' - ' . mi_date($x['e'])) . e(!empty($x['p']) ? ' (' . t('أسبوع غير مكتمل') . ')' : '') . '</td><td>' . e($fmt($x['n'])) . '</td></tr>';
    return $h . '</tbody></table></div></details>';
};
$nf = function ($v) { return number_format((float)$v); }; 
// محور القيمة بأرقام مستديرة في عملة العرض نفسها
$vser = array_map(function ($x) use ($cx) { $x['n'] = $x['n'] * $cx[2]; return $x; }, $D['vser']); $vf = function ($v) use ($cur, $cx) { return $v > 0 ? mi_money((float)$v / $cx[2], $cur) : '0'; }; $va = function ($v) use ($vf, $cx, $cur) { return trim(str_replace([$cx[1], '$', strtoupper($cur) . ' '], '', $vf($v))); };
/** أشرطة أفقية مرتبة: [اسم HTML، رقم، نص الرقم، رابط] */
$bars = function (array $rows) { $m = 0; foreach ($rows as $r) $m = max($m, $r[1]); $h = '<ul class="mx-bars">'; foreach ($rows as $r) { $in = '<span class="n">' . $r[0] . '</span><span class="t"><i style="width:' . ($m ? max(1.5, round($r[1] / $m * 100, 1)) : 0) . '%"></i></span><b>' . e($r[2]) . '</b>'; $h .= '<li>' . (!empty($r[3]) ? '<a href="' . e($r[3]) . '"' . (strpos($r[3], 'p=market_index') !== false ? ' data-mx' : '') . '>' . $in . '</a>' : '<div>' . $in . '</div>') . '</li>'; } return $h . '</ul>'; };

/* ----- المؤشرات الرئيسية ----- */
$fit = []; foreach ($M['ids'] as [$i, $s, $c]) if (($f['co'] === '' || $f['co'] === $c) && ($f['sec'] === '' || $f['sec'] === $s)) $fit[] = $i;
$kpis = function () use ($ixT, $ixA, $link, $nm, $D, $S, $f, $cur, $delta, $flag, $M, $rep, $fit) {
    $spark = function (array $s) { $s = array_slice(array_column($s, 'n'), -24); $m = max($s ?: [0]); if (count($s) < 4 || $m <= 0) return ''; $h = '<span class="mx-sp" aria-hidden="true" dir="ltr">'; foreach ($s as $i => $v) $h .= '<i' . ($i >= count($s) - 1 ? ' class="on"' : '') . ' style="height:' . max(4, round($v / $m * 100)) . '%"></i>'; return $h . '</span>'; };
    $tile = function ($l, $v, $s, $x = '', $href = '') { $tg = $href ? 'a href="' . e($href) . '"' . (strpos($href, 'p=market_index') !== false ? ' data-mx' : '') : 'div'; return '<' . $tg . ' class="mx-k"><span class="l">' . e($l) . '</span><span class="v">' . $v . $x . '</span><span class="s">' . $s . '</span></' . ($href ? 'a' : 'div') . '>'; };
    $seen = mi_date((int)(strtotime(MI_SEEN_SINCE . ' UTC') / 86400));
    $newTxt = !$D['newOk'] ? t('بدأ الرصد اليومي في %s', $seen) : ($D['g'] !== null ? t('%s جديدة خلال الفترة، مقابل %s قبلها', number_format($D['new']), number_format($D['prev'])) : ($D['pub'] ? t('%s جديدة خلال الفترة', number_format($D['new'])) : t('%s جديدة رصدناها منذ %s', number_format($D['new']), mi_date($D['newFrom']))));
    if ($D['nodl']) $newTxt .= ' · ' . t('عدا %s بلا موعد معلن', number_format($D['nodl']));
    if ($f['co'] === '' && $D['cos'] > 1) $newTxt = t('الأسواق: %s', number_format($D['cos'])) . ' · ' . $newTxt;
    $h = '<div class="mx-hero"><a class="mx-hk" href="' . e($ixT()) . '"><span class="l">' . e(t('منافسات مفتوحة الآن')) . '</span><span class="v">' . number_format($D['open']) . '</span><span class="s">' . $delta($D['g']) . '<span>' . e($newTxt) . '</span></span>' . $spark($D['serOk'] ? $D['ser'] : []) . '</a>';
    $h .= '<a class="mx-hk" href="' . e($ixA()) . '"><span class="l">' . e(t('قيمة العقود المعلنة')) . '</span><span class="v">' . e($D['val'] ? mi_money($D['val'], $cur) : '-') . '</span><span class="s"><span>' . e($D['an'] ? t('أُعلنت قيمة %s من أصل %s رصدناها في الفترة', number_format($D['vn']), number_format($D['an'])) : t('لم نرصد عقودًا معلنة في هذه الفترة')) . '</span></span>' . $spark($D['vser']) . '</a></div><div class="mx-ks">';
    $h .= $tile(t('تُغلق خلال 7 أيام'), number_format($D['c7']), e(t('%s منها خلال 3 أيام', number_format($D['c3']))), '', $D['c7'] ? $ixT(['dl' => 'w']) : '');
    if ($f['co'] === '') $h .= $tile(t('الأسواق المرصودة'), number_format($D['cos']), e($f['sec'] === '' ? t('دولة فيها منافسات مفتوحة') : t('دولة فيها منافسات مفتوحة في هذا القطاع')), '', '#mx-co');
    if ($f['sec'] === '') $h .= $D['act'] ? $tile(t('أنشط القطاعات'), e($S[$D['act']][0]), e(t('مفتوحة الآن: %s', number_format($D['sec'][$D['act']]['open']))), '', $link(['sec' => $D['act']])) : '';
    if ($f['sec'] === '' && $D['best'] !== null && $D['sec'][$D['best']]['g'] >= 0) /* تراجع القطاعات كلها ليس إنجازًا يُعرض هنا */ $h .= $tile($D['sec'][$D['best']]['g'] > 0 ? t('أسرع القطاعات نموًا') : t('أكثر القطاعات استقرارًا'), e($S[$D['best']][0]), $delta($D['sec'][$D['best']]['g']), '', $link(['sec' => $D['best']]));
    $sh = $D['max'] && $D['val'] ? (int)round($D['max']['usd'] / $D['val'] * 100) : 0; $warn = $D['max'] && ($sh >= 25 || $D['max']['win'] === '') ? '<em class="mx-w1">' . e(implode(' · ', array_filter([t('من خبر واحد'), $D['max']['win'] === '' ? t('بلا فائز مذكور') : '', $sh >= 25 ? t('%s من قيمة الفترة', $sh . '%') : '']))) . '</em>' : ''; // رقم واحد يرفع الإجمالي: نقول ذلك بجواره
    $h .= $tile(t('أكبر عقد منفرد'), e($D['max'] ? mi_money($D['max']['usd'], $cur) : '-'), $D['max'] ? $flag($D['max']['co']) . '<bdi>' . e($D['max']['cl'] !== '' ? $D['max']['cl'] : tnd_country_name($D['max']['co'], false)) . '</bdi>' . $warn : e(t('لا عقد منفرد معلن')), '', $D['max'] ? url('tender_awards', ['id' => $D['max']['id']]) : '');
    $h .= $tile(t('وسيط قيمة العقد'), e($D['med'] ? mi_money($D['med'], $cur) : '-'), e(t('للعقود المنفردة')));
    if ($D['lead'] !== null && $D['pub']) $h .= $tile(t('وسيط مهلة التقديم'), e(mi_n((int)$D['lead'], 'day')), e(t('من الطرح إلى الإغلاق')));
    if ($f['co'] !== '' && $D['buyN']) $h .= $tile(t('الجهات الطارحة'), number_format($D['buyN']), e(t('جهة لديها منافسات مفتوحة')));
    if ($D['off']) $h .= $tile(t('ترسيات رسمية'), number_format($D['off']['n']), e(t('من البوابة الحكومية في الفترة')), '', $ixA(['off' => '1']));
    if (!$rep) $h .= $tile(t('تناسب شركتك'), number_format(count($fit)), e($M['words'] ? t('مفتوحة أو بلا موعد معلن') : t('أضف خدماتك في قاعدة المعرفة لنطابقها')), '', $M['words'] ? $ixT(['fit' => '1']) : url('knowledge'));
    return $h . '</div>';
};
$insights = function () use ($D) { $i = mi_insights($D); if (!$i) return ''; $h = '<section class="mx-ins"><h2>' . ui_icon('bulb', 'w-4 h-4') . e(t('أبرز ما في السوق')) . '</h2><ul>'; foreach ($i as [$ic, $tx]) $h .= '<li>' . ui_icon($ic, 'w-4 h-4') . '<span>' . e($tx) . '</span></li>'; return $h . '</ul></section>'; };

/* ----- بطاقة السوق المختار: مصادره وحدود بياناته ----- */
$market = function () use ($D, $f, $flag, $rep) {
    if ($f['co'] === '' || !$D['cs']) return '';
    $nm = mi_src_names(); $cs = $D['cs']; uasort($cs, function ($a, $b) { return [$b['open'], $b['n']] <=> [$a['open'], $a['n']]; }); $last = ''; foreach ($cs as $x) if ($x['last'] > $last) $last = $x['last'];
    $lim = [];
    if (!$D['pub']) $lim[] = t('لا تنشر مصادر هذا السوق تاريخ الطرح في أغلب إعلاناتها، فنعدّ الجديد من يوم رصدنا له.');
    if ($D['open'] && $D['agShare'] < .5) $lim[] = t('اسم الجهة الطارحة مذكور في %s فقط من المنافسات المفتوحة.', round($D['agShare'] * 100) . '%');
    if (!$D['an'] && !$D['off']) $lim[] = t('لم نرصد عقودًا معلنة لهذا السوق في الفترة المختارة.');
    $h = '<section class="mx-mk"><div class="mx-mk-h">' . $flag($f['co'], 'mx-fl lg') . '<div><h2>' . e(t('سوق %s', tnd_country_name($f['co'], false))) . '</h2><p>' . e(t('كل ما في الصفحة الآن خاص بهذا السوق ومصادره.')) . ($last ? ' ' . e(t('آخر سحب من مصادره: %s.', fmt_date($last, 'd/m/Y'))) : '') . '</p></div>';
    if (!$rep) $h .= '<a class="mx-btn" data-mx href="' . e(url('market_index', array_filter(['sec' => $f['sec'], 'per' => $f['per'] === '30' ? '' : $f['per'], 'cur' => $f['cur'] === 'sar' ? '' : $f['cur']]))) . '">' . ui_icon('globe', 'w-4 h-4') . e(t('كل الأسواق')) . '</a>';
    $h .= '</div><ul class="mx-srcs" aria-label="' . e(t('مصادر هذا السوق')) . '">'; foreach ($cs as $k => $x) $h .= '<li><b>' . e($nm[$k] ?? $k) . '</b><span>' . e(t('مفتوحة %s من %s مرصودة', number_format($x['open']), number_format($x['n']))) . '</span></li>'; $h .= '</ul>';
    if ($lim) { $h .= '<ul class="mx-lim">'; foreach ($lim as $x) $h .= '<li>' . ui_icon('bulb', 'w-3.5 h-3.5') . '<span>' . e($x) . '</span></li>'; $h .= '</ul>'; }
    return $h . '</section>';
};

/* ----- سوقان جنبًا إلى جنب، بالمرشحات نفسها ----- */
$compare = function (string $o) use ($D, $f, $cur, $head, $flag, $S, $link) {
    $E = mi_data(array_merge($f, ['co' => $o])); $n = fn($v) => number_format((float)$v); $m = fn($v) => $v ? mi_money((float)$v, $cur) : '-';
    $nw = fn($x) => $x['newOk'] ? $n($x['new']) . ($x['newFrom'] > $x['from'] ? ' (' . t('منذ %s', mi_date($x['newFrom'])) . ')' : '') : '-';
    $R = [[t('منافسات مفتوحة الآن'), fn($x) => $n($x['open']), 'open'], [t('بلا موعد معلن'), fn($x) => $n($x['nodl']), ''], [t('تُغلق خلال 7 أيام'), fn($x) => $n($x['c7']), 'c7'], [t('جديدة في الفترة'), $nw, ''], [t('التغيّر عن الفترة السابقة'), fn($x) => $x['g'] === null ? '-' : ($x['g'] > 0 ? '+' : '') . $x['g'] . '%', ''], [t('قيمة العقود المعلنة'), fn($x) => $m($x['val']), 'val'], [t('عدد العقود المعلنة'), fn($x) => $n($x['an']), 'an'], [t('وسيط قيمة العقد'), fn($x) => $m($x['med']), ''], [t('أنشط القطاعات'), fn($x) => $x['act'] ? $S[$x['act']][0] : '-', '']];
    $h = '<section class="mx-card" id="mx-vs">' . $head('mx-vs', t('مقارنة سوقين'), t('بالقطاع والفترة نفسيهما. الجديد يُحسب بتاريخ الطرح إن نشرته مصادر السوق، وإلا بيوم رصدنا له.'), '<a class="mx-lk" data-mx href="' . e($link([])) . '">' . e(t('إلغاء المقارنة')) . '</a>') . '<div class="mx-tw"><table class="mx-t mx-cmp" data-no-search><thead><tr><th scope="col">' . e(t('المؤشر')) . '</th>';
    foreach ([$f['co'], $o] as $c) $h .= '<th scope="col">' . $flag($c) . ' ' . e(tnd_country_name($c, false)) . '</th>'; $h .= '</tr></thead><tbody>';
    foreach ($R as [$l, $fn, $k]) { $a = $k ? (float)$D[$k] : 0; $b = $k ? (float)$E[$k] : 0; $h .= '<tr><th scope="row">' . e($l) . '</th><td' . ($a > $b ? ' class="hi"' : '') . '><bdi>' . e($fn($D)) . '</bdi></td><td' . ($b > $a ? ' class="hi"' : '') . '><bdi>' . e($fn($E)) . '</bdi></td></tr>'; }
    return $h . '</tbody></table></div></section>';
};

/* ----- النشاط عبر الزمن ----- */
$activity = function (bool $both = false) use ($cx, $D, $f, $head, $cols, $nf, $vser, $vf, $va, $cur, $empty) {
    $seen = mi_date((int)(strtotime(MI_SEEN_SINCE . ' UTC') / 86400), true); $wait = !$D['serOk']; // لم تكتمل بعد ثلاثة أسابيع بيوم الرصد
    $n = !$wait && ($D['newOk'] || count($D['ser']) > 1) ? $cols($D['ser'], 'n', $nf, $nf, $D['wk'], t('عدد المنافسات المطروحة')) : ''; $v = $cols($vser, 'v', $vf, $va, $D['wk'], t('قيمة العقود المعلنة عبر الزمن'));
    $nn = $n ?: $empty($wait ? t('يظهر رسم المنافسات الجديدة بعد اكتمال ثلاثة أسابيع من الرصد اليومي، الذي بدأ في %s.', $seen) : t('لا منافسات بتاريخ طرح معلوم في هذه الفترة.')); $vv = $v ?: $empty(t('لا عقود معلنة القيمة في هذه الفترة.')); $def = $n === '' && $v !== '' ? 'v' : 'n';
    $note = $wait ? '' : ($D['pub'] ? t('المنافسات حسب تاريخ طرحها المعلن في مصادر هذا السوق.') : ($f['co'] === '' ? t('المنافسات حسب يوم رصدنا لها في كل الأسواق، لأن أغلب المصادر لا تنشر تاريخ الطرح. بدأ الرصد اليومي في %s.', $seen) : t('المنافسات حسب يوم رصدنا لها، لأن مصادر هذا السوق لا تنشر تاريخ الطرح. بدأ الرصد في %s.', $seen)));
    $noteV = t('قيمة العقود المعلنة (%s)، حسب تاريخ إعلانها.', $cx[0]);
    if ($both) return ($n ? '<section class="mx-card">' . $head('mx-act', t('عدد المنافسات المطروحة'), $note) . $nn . '</section>' : '') . '<section class="mx-card">' . $head('mx-val', t('قيمة العقود المعلنة عبر الزمن'), $noteV) . $vv . '</section>';
    if ($wait && $v !== '') return '<section class="mx-card" id="mx-act">' . $head('mx-act', t('قيمة العقود المعلنة عبر الزمن'), $D['wk'] ? t('كل عمود أسبوع يبدأ من الأحد') : t('كل عمود يوم')) . $v . '<p class="mx-note">' . e($noteV) . ' ' . e(t('يظهر رسم المنافسات الجديدة بعد اكتمال ثلاثة أسابيع من الرصد اليومي، الذي بدأ في %s.', $seen)) . '</p></section>';
    $side = '<div class="mx-seg" role="tablist" aria-label="' . e(t('نشاط السوق عبر الزمن')) . '" data-seg="act"><button type="button" role="tab" id="mx-tb-n" aria-controls="mx-tp-n" data-v="n" tabindex="' . ($def === 'n' ? '0' : '-1') . '" aria-selected="' . ($def === 'n' ? 'true' : 'false') . '">' . e(t('عدد المنافسات')) . '</button><button type="button" role="tab" id="mx-tb-v" aria-controls="mx-tp-v" data-v="v" tabindex="' . ($def === 'v' ? '0' : '-1') . '" aria-selected="' . ($def === 'v' ? 'true' : 'false') . '">' . e(t('قيمة العقود')) . '</button></div>';
    return '<section class="mx-card" id="mx-act">' . $head('mx-act', t('نشاط السوق عبر الزمن'), $D['wk'] ? t('كل عمود أسبوع يبدأ من الأحد') : t('كل عمود يوم'), $side) . '<div data-pane="act:n" id="mx-tp-n" role="tabpanel" aria-labelledby="mx-tb-n"' . ($def === 'n' ? '' : ' hidden') . '>' . $nn . ($note !== '' ? '<p class="mx-note">' . e($note) . '</p>' : '') . '</div><div data-pane="act:v" id="mx-tp-v" role="tabpanel" aria-labelledby="mx-tb-v"' . ($def === 'v' ? '' : ' hidden') . '>' . $vv . '<p class="mx-note">' . e($noteV) . '</p></div></section>';
};
$deadlines = function () use ($ixT, $D, $head, $bars) { $l = [t('خلال 3 أيام'), t('4 إلى 7 أيام'), t('8 إلى 14 يومًا'), t('15 إلى 30 يومًا'), t('أكثر من 30 يومًا')]; $r = []; foreach ($D['dl'] as $i => $n) $r[] = [e($l[$i]), $n, number_format($n), $n ? $ixT(['dl' => (string)$i]) : '']; return '<section class="mx-card">' . $head('mx-dl', t('متى تُغلق المنافسات المفتوحة'), t('حسب الوقت المتبقي على آخر موعد للتقديم')) . $bars($r) . '</section>'; };
$weekday = function () use ($D, $head, $bars) {
    if (!$D['pub'] || array_sum($D['wd']) < 40) return ''; $l = [t('الأحد'), t('الاثنين'), t('الثلاثاء'), t('الأربعاء'), t('الخميس'), t('الجمعة'), t('السبت')]; $r = []; foreach ($D['wd'] as $i => $n) $r[] = [e($l[$i]), $n / 8, number_format($n / 8, $n / 8 < 10 ? 1 : 0), ''];
    return '<section class="mx-card">' . $head('mx-wd', t('أيام الطرح'), t('متوسط المنافسات المطروحة لكل يوم، آخر 8 أسابيع')) . $bars($r) . '</section>';
};
/** أسلوب الطرح: يظهر حيث يذكر المصدر نوع المنافسة */
$kinds = function () use ($D, $head, $bars) {
    $t = array_sum($D['dir']); if ($t < 40 || !$D['dir'][0] || !$D['dir'][1]) return ''; $r = [[e(t('شراء مباشر')), $D['dir'][0], round($D['dir'][0] / $t * 100) . '%', ''], [e(t('منافسات عامة ومحدودة')), $D['dir'][1], round($D['dir'][1] / $t * 100) . '%', '']];
    return '<section class="mx-card">' . $head('mx-kd', t('أسلوب الطرح'), t('نصيب الشراء المباشر والمنافسات مما طُرح في الفترة، كما يذكره المصدر')) . $bars($r) . '</section>';
};

/* ----- الدول والمناطق ----- */
$map3 = function () use ($D) {
    $op = []; $nm = []; foreach ($D['co'] as $k => $c) { if ($c['open']) $op[$k] = (int)$c['open']; }
        foreach (['SA', 'AE', 'KW', 'QA', 'BH', 'OM', 'YE', 'IQ', 'SY', 'JO', 'LB', 'PS', 'EG', 'SD', 'LY', 'TN', 'DZ', 'MA', 'MR', 'SO', 'DJ', 'KM'] as $k) $nm[$k] = tnd_country_name($k, false);
    if (!$op) return '';
    return '<section class="mx-card mx-map"><div class="amap-box"><canvas id="amap" aria-label="' . e(t('خريطة المنافسات المفتوحة في الدول العربية')) . '" data-co="' . e((string)json_encode($op)) . '" data-names="' . e((string)json_encode($nm, JSON_UNESCAPED_UNICODE)) . '" data-u="' . e(t('منافسة مفتوحة')) . '" data-none="' . e(t('لا توجد منافسات مفتوحة الآن')) . '" data-hint="' . e(t('اسحب لتدوير الخريطة، واضغط على دولة لعرض مؤشراتها.')) . '"></canvas></div></section>';
};
$countries = function (int $lim = 10) use ($D, $f, $cur, $head, $flag, $link, $empty) {
    $tot = 0; $m = 0; foreach ($D['co'] as $c) { $tot += $c['open']; $m = max($m, $c['open']); } $win = $D['cmn'] <= $D['to'] ? ' ' . t('الجديدة محسوبة من %s إلى %s لكل الدول.', mi_date($D['cmn']), mi_date($D['to'])) : '';
    $h = '<section class="mx-card" id="mx-co">' . $head('mx-co', $f['co'] === '' ? t('الأسواق العربية') : t('مقارنة بالأسواق الأخرى'), ($f['sec'] ? t('المنافسات المفتوحة في قطاع %s لكل دولة.', mi_sectors()[$f['sec']][0]) : t('المنافسات المفتوحة الآن لكل دولة، وما أُعلن من عقودها في الفترة.')) . $win . ' ' . t('اختر دولة لعرض مؤشراتها الخاصة.')); if (!$tot) return $h . $empty(t('لا منافسات مفتوحة بهذه المرشحات.')) . '</section>';
    $h .= '<div class="mx-co" role="table" aria-label="' . e(t('الأسواق العربية')) . '"><div class="hd" role="row"><span role="columnheader">' . e(t('الدولة')) . '</span><span role="columnheader">' . e(t('الحصة')) . '</span><span role="columnheader">' . e(t('مفتوحة')) . '</span><span role="columnheader" class="x">' . e(t('تُغلق خلال 7 أيام')) . '</span><span role="columnheader" class="w">' . e(t('جديدة')) . '</span><span role="columnheader">' . e(t('عقود معلنة')) . '</span></div>'; $i = 0;
    foreach ($D['co'] as $k => $c) { if (!$c['open'] && !$c['val']) continue; $i++; $on = $f['co'] === $k; $h .= '<div role="row" class="rw' . ($on ? ' on' : '') . ($i > $lim && !$on ? ' mx-more' : '') . '" style="--w:' . round($c['open'] / max(1, $m) * 100, 1) . '%"><span role="cell">' . $flag($k) . '<a data-mx data-c="' . e($k) . '" href="' . e($link(['co' => $on ? '' : $k])) . '"' . ($on ? ' aria-current="true"' : '') . '>' . e(tnd_country_name($k, false)) . '</a></span><span role="cell" class="p">' . ($c['open'] ? (($pc = $c['open'] / $tot * 100) < 1 ? '<bdi dir="ltr">&lt;1%</bdi>' : round($pc) . '%') : '-') . '</span><span role="cell" class="n">' . number_format($c['open']) . '</span><span role="cell" class="x" data-l="' . e(t('تُغلق خلال 7 أيام')) . '">' . number_format($c['c7']) . '</span><span role="cell" class="w" data-l="' . e(t('جديدة')) . '">' . ($win !== '' ? number_format($c['new']) : '-') . '</span><span role="cell" class="m">' . e($c['val'] ? mi_money($c['val'], $cur) : '-') . '</span></div>'; }
    return $h . '</div>' . ($i > $lim ? '<button type="button" class="mx-all" data-more>' . e(t('عرض كل الدول (%s)', $i)) . '</button>' : '') . '</section>';
};
$regions = function () use ($ixT, $D, $f, $head, $bars) { if ($f['co'] === '' || count($D['rg']) < 2) return ''; $r = []; foreach (array_slice($D['rg'], 0, 13, true) as $k => $n) $r[] = [e(t($k)), $n, number_format($n), $ixT(['ixrg' => (string)$k])]; return '<section class="mx-card">' . $head('mx-rg', t('مناطق %s', tnd_country_name($f['co'], false)), t('المنافسات المفتوحة التي تذكر منطقتها، وعددها %s', number_format(array_sum($D['rg'])))) . $bars($r) . '</section>'; };

/* ----- القطاعات ----- */
$mob = function (bool $on) { return $on ? '<button type="button" class="mx-all mob" data-more>' . e(t('عرض المزيد')) . '</button>' : ''; }; // على الجوال: أول العناصر، والبقية بضغطة
$sectors = function (bool $tools = true) use ($mob, $D, $S, $f, $cur, $head, $delta, $flag, $link) {
    $rows = array_filter($D['sec'], function ($s) { return $s['open'] || $s['new'] || $s['val']; }); uasort($rows, function ($a, $b) { return $b['open'] <=> $a['open']; }); if (isset($rows['other'])) { $o = $rows['other']; unset($rows['other']); $rows['other'] = $o; }
    $hasG = (bool)array_filter($rows, function ($s) { return $s['g'] !== null; }); $all = $f['co'] === ''; // عمود النمو يظهر حيث تصح المقارنة، وعمود السوق الأكبر في الصورة العامة فقط
    $side = $tools ? '<div class="mx-seg" data-sort><button type="button" data-k="open" aria-pressed="true">' . e(t('الأكثر طرحًا')) . '</button>' . ($hasG ? '<button type="button" data-k="g" aria-pressed="false">' . e(t('الأسرع نموًا')) . '</button>' : '') . '<button type="button" data-k="val" aria-pressed="false">' . e(t('الأعلى قيمة')) . '</button></div>' : '';
    $sub = $hasG ? t('النمو مقارنة بالفترة المماثلة قبلها (%s إلى %s)', mi_date($D['pFrom']), mi_date($D['pTo'])) : ($D['pub'] ? t('النمو يظهر عند توفر فترة سابقة مماثلة قابلة للمقارنة') : ($D['newOk'] ? t('الجديد محسوب من يوم رصدنا للمنافسة، من %s إلى %s. يظهر النمو بعد اكتمال فترتين متماثلتين من الرصد المنتظم.', mi_date($D['newFrom']), mi_date($D['to'])) : t('يظهر النمو بعد اكتمال فترتين متماثلتين من الرصد المنتظم.')));
    $h = '<section class="mx-card" id="mx-sec">' . $head('mx-sec', t('القطاعات'), $sub, $side) . '<div class="mx-tw"><table class="mx-t mx-ts" data-no-search><thead><tr><th scope="col">' . e(t('القطاع')) . '</th><th scope="col" class="r">' . e(t('مفتوحة الآن')) . '</th><th scope="col" class="r">' . e($D['pub'] ? t('جديدة في الفترة') : t('جديدة مرصودة')) . '</th><th scope="col" class="r">' . e(t('عقود معلنة')) . '</th>' . ($hasG ? '<th scope="col" class="r">' . e(t('النمو')) . '</th>' : '') . ($all ? '<th scope="col">' . e(t('السوق الأكبر')) . '</th>' : '') . ($hasG ? '<th scope="col">' . e(t('الزخم')) . '</th>' : '') . '</tr></thead><tbody>';
    $mo = ['up' => ['up', 'trend_up', t('صاعد')], 'flat' => ['fl', 'chevron-right', t('مستقر')], 'down' => ['dn', 'trend_down', t('متراجع')]];
    $ri = 0; $lN = e($D['pub'] ? t('جديدة في الفترة') : t('جديدة مرصودة')); foreach ($rows as $k => $s) { $m = $mo[$s['m']] ?? null; $on = $f['sec'] === $k; $h .= '<tr class="' . ($on ? 'on' : '') . (++$ri > 6 && !$on ? ' mx-mm' : '') . '" data-open="' . $s['open'] . '" data-g="' . ($s['g'] ?? -9999) . '" data-val="' . round($s['val']) . '" data-last="' . ($k === 'other' ? 1 : 0) . '"><td><a data-mx href="' . e($link(['sec' => $on ? '' : $k])) . '"><span class="ic">' . ui_icon($S[$k][1], 'w-4 h-4') . '</span>' . e($S[$k][0]) . '</a></td><td class="r" data-l="' . e(t('مفتوحة الآن')) . '"><b>' . number_format($s['open']) . '</b></td><td class="r" data-l="' . $lN . '">' . ($D['newOk'] ? number_format($s['new']) : '-') . '</td><td class="r" data-l="' . e(t('عقود معلنة')) . '">' . e($s['val'] ? mi_money($s['val'], $cur) : '-') . '</td>' . ($hasG ? '<td class="r" data-l="' . e(t('النمو')) . '">' . ($delta($s['g']) ?: '-') . '</td>' : '') . ($all ? '<td data-l="' . e(t('السوق الأكبر')) . '">' . ($s['top'] ? $flag($s['top']) . ' ' . e(tnd_country_name($s['top'], false)) : '-') . '</td>' : '') . ($hasG ? '<td data-l="' . e(t('الزخم')) . '">' . ($m ? '<span class="mx-m ' . $m[0] . '">' . ui_icon($m[1], 'w-3.5 h-3.5') . e($m[2]) . '</span>' : '-') . '</td>' : '') . '</tr>'; }
    return $h . '</tbody></table></div>' . $mob($ri > 6) . '</section>';
};

/* ----- الجهات ----- */
$buyers = function () use ($ixT, $ixA, $nm, $mob, $D, $S, $f, $cur, $head, $flag) {
    // كل بطاقة تظهر إذا كان في السوق المختار ما يملؤها
    $cards = [];
    foreach ([['cl', t('أكبر المشترين'), t('بقيمة العقود التي أعلنوها')], ['win', t('أكبر الفائزين'), t('بقيمة العقود المعلنة')]] as [$k, $t1, $t2]) { $r = array_filter(array_slice($D[$k], 0, 5), function ($x) { return $x['v'] > 0; }); if (!$r) continue; $c = '<section class="mx-card">' . $head('mx-' . $k, $t1, $t2) . '<ol class="mx-rk sm">'; foreach (array_values($r) as $i => $x) $c .= '<li><span class="i">' . ($i + 1) . '</span>' . $flag($x['co']) . '<a class="n" dir="auto" href="' . e($ixA([$k => $x['k']])) . '">' . e($nm($x['n'])) . '</a><b>' . e(mi_money($x['v'], $cur)) . '</b></li>'; $cards[] = $c . '</ol></section>'; }
    if (!$D['buy']) return $cards ? '<div class="mx-g2" id="mx-buy">' . implode('', $cards) . '</div>' : '';
    $b1 = '<section class="mx-card' . ($cards ? ' mx-w2' : '') . '">' . $head('mx-buy', t('الجهات الأكثر طرحًا'), $f['co'] === '' ? t('أبرز جهتين في كل سوق تذكر مصادره اسم الجهة، مرتبة بعدد المنافسات المفتوحة الآن') : t('مرتبة بعدد المنافسات المفتوحة الآن')) . '<ol class="mx-rk">';
    foreach ($D['buy'] as $i => $b) { arsort($b['s']); $b1 .= '<li' . ($i > 4 ? ' class="mx-mm"' : '') . '><span class="i">' . ($i + 1) . '</span>' . $flag($b['co']) . '<span class="n"><a dir="auto" href="' . e($ixT(['ag' => $b['n'], 'co' => $b['co']])) . '">' . e($nm($b['n'])) . '</a><small>' . e($S[array_key_first($b['s'])][0]) . '</small></span><b>' . number_format($b['open']) . '<small>' . e(t('مفتوحة')) . '</small></b>' . ($D['newOk'] ? '<b class="q">' . number_format($b['new']) . '<small>' . e(t('جديدة')) . '</small></b>' : '') . '</li>'; }
    $b1 .= '</ol>' . $mob(count($D['buy']) > 5) . '</section>';
    return $cards ? '<div class="mx-g3" id="mx-buy">' . $b1 . '<div class="mx-st">' . implode('', $cards) . '</div></div>' : '<div id="mx-buy">' . $b1 . '</div>';
};

/* ----- الفرص والعقود ----- */
$opp = function (string $kind) use ($ixT, $nm, $mob, $D, $M, $f, $head, $flag, $empty, $left, $fit) {
    if ($kind === 'bk') { $seen = []; $rows = array_slice(array_filter(mi_tenders(array_keys($D['bk'])), function ($r) use (&$seen) { $k = tnd_key((string)$r['name']); if (isset($seen[$k])) return false; return $seen[$k] = true; }), 0, 6); $t1 = t('أكبر الفرص المفتوحة'); $t2 = t('لا تعلن المنافسات قيمتها مسبقًا، فرتبناها بسعر كراسة الشروط، وهو أقرب دليل على حجم المشروع'); $no = t('لا منافسات مفتوحة بسعر كراسة معلن في هذه المرشحات.'); }
    elseif ($kind === 'soon') { $rows = mi_tenders(array_slice($D['soon'], 0, 6)); $t1 = t('تُغلق قريبًا'); $t2 = $f['co'] === '' ? t('أقرب المنافسات إغلاقًا خلال 7 أيام، منافستان لكل سوق على الأكثر') : t('أقرب المنافسات إغلاقًا خلال 7 أيام'); $no = t('لا منافسات تُغلق خلال 7 أيام بهذه المرشحات.'); }
    else { $ids = $fit; $rows = mi_tenders(array_slice($ids, 0, 6)); $t1 = t('فرص تناسب شركتك'); $t2 = t('الأقرب إغلاقًا أولًا، من أصل %s تطابق كلماتك', number_format(count($ids))); $no = $M['words'] ? t('لا منافسات مطابقة بهذه المرشحات.') : t('أضف خدماتك في قاعدة المعرفة لنطابقها'); }
    $h = '<section class="mx-card">' . $head('mx-' . $kind, $t1, $t2, $kind !== 'bk' && $rows ? '<a class="mx-lk" href="' . e($kind === 'fit' ? $ixT(['fit' => '1']) : $ixT(['dl' => 'w'])) . '">' . e(t('عرض الكل')) . '</a>' : ''); if (!$rows) return $h . $empty($no) . '</section>'; $h .= '<ul class="mx-op">';
    $tn = lang() === 'en' ? tnl_get(array_column($rows, 'name')) : []; foreach ($rows as $ri => $r) $h .= '<li' . ($ri > 2 ? ' class="mx-mm"' : '') . '><a href="' . e(url('tenders', ['open' => $r['id'], 'all' => '1'])) . '"><span class="n" dir="auto">' . e(mb_strimwidth((string)($tn[$r['name']] ?? $r['name']), 0, 130, '…')) . '</span><span class="m">' . $flag((string)$r['country']) . '<bdi>' . e(mi_is_feed((string)$r['src'], (string)$r['agency']) ? tnd_country_name((string)$r['country'], false) : mb_strimwidth(mi_name(mi_org((string)$r['agency'])[1] ?: (string)$r['agency']), 0, 60, '…')) . '</bdi></span><span class="e">' . ($kind === 'bk' ? '<b>' . e(t('الكراسة %s', number_format((float)$r['booklet']) . ' ' . mi_cur_label((string)$r['country']))) . '</b>' : '') . '<span>' . ui_icon('timer', 'w-3.5 h-3.5') . e(t('متبقٍّ: %s', $left($r['deadline']))) . '</span></span></a></li>';
    return $h . '</ul>' . $mob(count($rows) > 3) . '</section>';
};
$awards = function (int $lim = 6) use ($ixA, $mob, $D, $S, $f, $cur, $head, $flag, $empty) {
    $h = '<section class="mx-card" id="mx-aw">' . $head('mx-aw', t('أكبر العقود المعلنة'), t('من أخبار الترسيات المحررة في الفترة المختارة'), '<a class="mx-lk" href="' . e($ixA()) . '">' . e(t('كل الترسيات')) . '</a>'); $r = array_filter(array_slice($D['aw'], 0, $lim), function ($a) { return $a['usd'] > 0; }); if (!$r) return $h . $empty(t('لا عقود معلنة القيمة في هذه الفترة.')) . '</section>';
    $h .= '<div class="mx-tw"><table class="mx-t mx-ta" data-no-search><thead><tr><th scope="col">' . e(t('القيمة')) . '</th><th scope="col">' . e(t('العقد')) . '</th><th scope="col">' . e(t('الفائز')) . '</th><th scope="col">' . e(t('التاريخ')) . '</th></tr></thead><tbody>'; $ri = 0; foreach ($r as $a) $h .= '<tr' . (++$ri > 4 ? ' class="mx-mm"' : '') . '><td class="v"><b>' . e(mi_money($a['usd'], $cur)) . '</b>' . ($a['multi'] ? '<small>' . e(t('عدة عقود')) . '</small>' : '') . ($a['est'] ? '<small>' . e(t('تقديرية')) . '</small>' : '') . ($a['cond'] ? '<small>' . e(t('مشروطة')) . '</small>' : '') . '</td><td><a href="' . e(url('tender_awards', ['id' => $a['id']])) . '" dir="auto">' . e(mb_strimwidth($a['t'], 0, 150, '…')) . '</a><small>' . $flag($a['co']) . e(tnd_country_name($a['co'], false)) . ' · ' . e($S[$a['sec']][0]) . '</small></td><td dir="auto">' . e($a['win'] !== '' ? $a['win'] : '-') . '</td><td class="nw">' . e(mi_date($a['d'])) . '</td></tr>';
    return $h . '</tbody></table></div>' . $mob(count($r) > 4) . '</section>';
};
/** الترسيات الرسمية من بوابة الدولة المختارة: منفصلة عن عقود الأخبار */
$official = function () use ($ixA, $nm, $D, $f, $cur, $head) {
    $o = $D['off']; if (!$o) return '';
    $h = '<section class="mx-card" id="mx-off">' . $head('mx-off', $f['co'] === 'SA' ? t('الترسيات الرسمية في منصة اعتماد') : t('الترسيات الرسمية في البوابة الحكومية'), t('نتائج الترسية المنشورة رسميًّا في الفترة المختارة. أغلبها مشتريات صغيرة، فلا ندمجها مع قيمة العقود المعلنة في الأخبار.'), '<a class="mx-lk" href="' . e($ixA(['off' => '1'])) . '">' . e(t('كل الترسيات')) . '</a>');
    $h .= '<div class="mx-off"><div class="mx-of-k"><div><span>' . e(t('ترسيات في الفترة')) . '</span><b>' . number_format($o['n']) . '</b></div><div><span>' . e(t('إجمالي قيمتها')) . '</span><b>' . e($o['val'] ? mi_money($o['val'], $cur) : '-') . '</b></div><div><span>' . e(t('وسيط قيمة الترسية')) . '</span><b>' . e($o['med'] ? mi_money($o['med'], $cur) : '-') . '</b></div><div><span>' . e(t('شركات فائزة')) . '</span><b>' . number_format($o['winN']) . '</b></div></div>';
    foreach ([['win', t('الأكثر فوزًا'), t('بعدد الترسيات')], ['cl', t('الجهات الأكثر ترسية'), t('بعدد الترسيات')]] as [$k, $t1, $t2]) { if (!$o[$k]) continue; $h .= '<div><h3>' . e($t1) . '<small>' . e($t2) . '</small></h3><ol class="mx-rk sm">'; foreach ($o[$k] as $i => $x) $h .= '<li><span class="i">' . ($i + 1) . '</span><span class="n" dir="auto">' . e($nm($x['n'])) . '</span><b>' . number_format($x['c']) . '</b></li>'; $h .= '</ol></div>'; }
    return $h . '</div></section>';
};

/* ----- المنهجية والتغطية ----- */
$method = function (bool $open = false) use ($D, $head) {
    $nm = mi_src_names(); $reg = mi_date((int)(strtotime(MI_REG_SINCE . ' UTC') / 86400), true);
    $li = [t('المنافسات: كل ما ترصده المنصة من مصادرها. نعدّ الإعلان المكرر بين مصدرين مرة واحدة، ولا نعدّ مفتوحًا ما لم يُعلن موعد إغلاقه، لذلك يزيد العدد في صفحة المنافسات.'), t('القيمة: لا تُعلن المنافسات قيمتها التقديرية، فكل مبلغ هنا من عقد أُعلن فعلًا. نستبعد الاستثمارات والنطاقات وما ليس قيمة عقد.'), t('الجديد: السوق الذي تنشر مصادره تاريخ الطرح نعدّ الجديد فيه بذلك التاريخ. وبقية الأسواق نعدّ الجديد فيها من يوم رصدنا له، ابتداءً من %s.', mi_date((int)(strtotime(MI_SEEN_SINCE . ' UTC') / 86400), true)), t('النمو: مقارنة فترتين متماثلتين من المصادر نفسها فقط. بتاريخ الطرح من %s، وبيوم الرصد بعد اكتمال فترتين من السحب المنتظم الذي بدأ في %s. لا نعرض نموًا سنويًا قبل اكتمال سنة من البيانات.', mi_date((int)(strtotime(MI_SINCE . ' UTC') / 86400), true), $reg), t('القطاعات: من النشاط الرسمي للمنافسة، وإن غاب فتصنيف آلي من اسمها قد يخطئ أحيانًا.'), t('أكبر عقد والوسيط: من العقود المنفردة المؤكدة فقط، دون الإعلانات التي تجمع عدة عقود أو الترسيات المشروطة أو المبالغ التقديرية.'), t('العملات: عملات الخليج والأردن بأسعار ربطها الرسمية، والدينار الكويتي وبقية العملات بأسعار تقريبية. لا نحوّل العقود المعلنة بعملة لا سعر مستقرًّا لها، كالريال اليمني والليرة، فتُعدّ دون قيمة.')];
    $h = '<section class="mx-card" id="mx-how">' . $head('mx-how', t('كيف نحسب هذه المؤشرات'), t('بيانات المنصة نفسها، وحدود كل رقم فيها')) . '<ul class="mx-li">'; foreach ($li as $x) $h .= '<li>' . e($x) . '</li>'; $h .= '</ul><details class="mx-tb"' . ($open ? ' open' : '') . '><summary>' . e(t('المصادر وتغطيتها')) . '</summary><div><table data-no-search><thead><tr><th scope="col">' . e(t('المصدر')) . '</th><th scope="col">' . e(t('مرصودة')) . '</th><th scope="col">' . e(t('مفتوحة')) . '</th><th scope="col">' . e(t('ينشر تاريخ الطرح')) . '</th><th scope="col">' . e(t('آخر سحب')) . '</th></tr></thead><tbody>'; $src = $D['cs'] ?: $D['src']; uasort($src, function ($a, $b) { return $b['n'] <=> $a['n']; });
    foreach ($src as $k => $s) $h .= '<tr><td>' . e($nm[$k] ?? $k) . '</td><td>' . number_format($s['n']) . '</td><td>' . number_format($s['open']) . '</td><td>' . e($s['pub'] > $s['n'] * .9 ? t('نعم') : t('لا')) . '</td><td>' . e($s['last'] ? fmt_date($s['last'], 'd/m/Y') : '-') . '</td></tr>';
    return $h . '</tbody></table></div></details></section>';
};
$css = 'assets/market-index.css'; $js = 'assets/market-index.js';

/* ===================== التقرير الجاهز ===================== */
if ($rep) {
    render($rep[0], 'market_index', function () use ($rep, $rk, $D, $f, $S, $rgLabel, $kpis, $insights, $activity, $deadlines, $countries, $regions, $sectors, $buyers, $opp, $awards, $method, $weekday, $kinds, $market, $official, $css, $js, $cur) { ?>
      <link rel="stylesheet" href="<?= $css ?>?v=<?= asset_v($css) ?>">
      <div class="mx mx-rep" id="mx" data-rep="1">
        <div class="mx-rb">
          <a class="mx-btn" href="<?= e(url('market_index')) ?>"><?= ui_icon(lang() === 'en' ? 'chevron-left' : 'chevron-right', 'w-4 h-4') ?><?= e(t('مركز المؤشرات')) ?></a>
          <span class="sp"></span>
          <a class="mx-btn" href="<?= e(url('market_index', ['r' => $rk, 'cur' => $cur === 'usd' ? 'sar' : 'usd'])) ?>"><?= ui_icon('coins', 'w-4 h-4') ?><?= e($cur === 'usd' ? t('عرض بالريال') : t('عرض بالدولار')) ?></a>
          <a class="mx-btn" href="<?= e(url('market_index', array_filter(['r' => $rk, 'csv' => '1', 'cur' => $cur === 'sar' ? '' : $cur]))) ?>" download data-no-spa><?= ui_icon('download', 'w-4 h-4') ?>CSV</a>
          <button type="button" class="mx-btn pri" onclick="window.print()"><?= ui_icon('file', 'w-4 h-4') ?><?= e(t('طباعة أو حفظ PDF')) ?></button>
        </div>
        <article class="mx-sheet">
          <div class="mx-cv"><span><?= e($rep[2]) ?></span><h1><?= e($rep[0]) ?></h1><p><?= e($rep[1]) ?></p><p class="d"><?= e($rgLabel) ?><?= $f['co'] ? ' · ' . e(tnd_country_name($f['co'], false)) : '' ?><?= $f['sec'] ? ' · ' . e($S[$f['sec']][0]) : '' ?> · <?= e((string)ws('name')) ?></p></div>
          <?= $market() . $insights() . $kpis() . $activity(true) ?>
          <?= $f['co'] === '' ? $countries(12) : $regions() ?>
          <?= $f['sec'] === '' ? $sectors(false) : '' ?>
          <?= $buyers() ?>
          <?php $x2 = $weekday() ?: $kinds(); ?><?= $x2 ? '<div class="mx-g2">' . $deadlines() . $x2 . '</div>' : $deadlines() ?>
          <?= $official() . $awards(12) . $opp($f['co'] !== '' && count($D['bk']) >= 3 ? 'bk' : 'soon') . $method(true) ?>
        </article>
      </div>
      <script src="<?= $js ?>?v=<?= asset_v($js) ?>"></script>
    <?php }, ['hideTitle' => true]);
    return;
}

/* ===================== الصفحة ===================== */
render(t('مركز المؤشرات'), 'market_index', function () use ($mgr, $meId, $D, $f, $S, $M, $vs, $vk, $compare, $nm, $reports, $rgLabel, $age, $ago, $isOwner, $link, $kpis, $insights, $activity, $deadlines, $weekday, $kinds, $market, $official, $countries, $map3, $regions, $sectors, $buyers, $opp, $awards, $method, $css, $js) {
    $opt = function (array $o, string $v) { $h = ''; foreach ($o as $k => $l) $h .= '<option value="' . e((string)$k) . '"' . ((string)$k === $v ? ' selected' : '') . '>' . e($l) . '</option>'; return $h; };
    $cos = ['' => t('كل الأسواق')]; foreach (mi_cos() as $k) $cos[$k] = tnd_country_name($k, false); if ($f['co'] !== '') $cos[$f['co']] = tnd_country_name($f['co'], false); $secs = ['' => t('كل القطاعات')]; foreach ($S as $k => $s) $secs[$k] = $s[0]; ?>
  <link rel="stylesheet" href="<?= $css ?>?v=<?= asset_v($css) ?>">
  <div class="mx" id="mx" data-url="<?= e(url('market_index')) ?>" data-csrf="<?= e(csrf_token()) ?>" data-tnd="<?= e(url('tenders')) ?>" data-st="<?= e((string)(mi_rows()['st'] ?? '')) ?>" data-same="<?= e(t('لا أرقام جديدة حتى الآن. نعرضها عند وصولها في التحديث اليومي.')) ?>" data-say="<?= e(t('عُرضت المؤشرات: %s', implode('، ', array_filter([$f['co'] ? tnd_country_name($f['co'], false) : t('كل الأسواق'), $f['sec'] ? $S[$f['sec']][0] : '', $rgLabel, t('مفتوحة الآن: %s', number_format($D['open']))])))) ?>" data-wait="<?= e(t('جارٍ التحديث…')) ?>" data-3d="<?= e(json_encode(['assets/home-3d-scene.js?v=' . asset_v('assets/home-3d-scene.js'), 'assets/home-3d.js?v=' . asset_v('assets/home-3d.js')])) ?>" data-bg="<?= e(t('بدأ التحديث في الخلفية، وستظهر الأرقام الجديدة خلال دقائق.')) ?>" data-err="<?= e(t('حدثت مشكلة.')) ?>">
    <div class="mx-top">
      <p><?= e(t('نشاط المنافسات وقيمة العقود وحركة القطاعات والجهات في الدول العربية كلها، محسوبة من البيانات التي ترصدها منصتك. اختر دولة لتعرض مؤشراتها ومصادرها الخاصة.')) ?></p>
      <div class="mx-live"><span class="<?= $age !== null && $age < 30 * 3600 ? 'ok' : 'old' ?>"><i></i><?= e($age === null ? $ago(null) : t('آخر تحديث للبيانات %s', $ago($age))) ?></span><span class="day"><?= e(t('يتحدّث تلقائيًا كل يوم')) ?></span>
        <?php if ($isOwner): ?><button type="button" class="mx-btn" data-pull><?= ui_icon('refresh', 'w-4 h-4') ?><span><?= e(t('تحديث')) ?></span></button><?php endif; ?>
        <details class="mx-ex" data-csv><summary class="mx-btn"><?= ui_icon('download', 'w-4 h-4') ?><?= e(t('تصدير')) ?></summary><div>
          <a href="<?= e($link(['csv' => 'x'])) ?>" download data-no-spa><b>Excel</b><small><?= e(t('كل الجداول، ورقة لكل جدول')) ?></small></a>
          <?php foreach (['sec' => t('القطاعات'), 'co' => t('الدول'), 'buy' => t('الجهات الأكثر طرحًا'), 'aw' => t('العقود المعلنة')] as $k => $l) if ($k !== 'buy' || $D['buyAll']) echo '<a href="' . e($link(['csv' => $k])) . '" download data-no-spa><b>' . e($l) . '</b><small>CSV</small></a>'; ?>
          <a href="<?= e($link(['csv' => '1'])) ?>" download data-no-spa><b><?= e(t('كل الجداول في ملف واحد')) ?></b><small>CSV</small></a></div></details></div>
    </div>
    <form class="mx-f" data-f method="get" action="index.php"><input type="hidden" name="p" value="market_index">
      <label><?= ui_icon('calendar', 'w-4 h-4') ?><select name="per" aria-label="<?= e(t('الفترة')) ?>"><?= $opt(mi_periods(), $f['per']) ?></select></label>
      <span class="mx-cr"<?= $f['per'] === 'c' ? '' : ' hidden' ?>><input type="date" name="from" value="<?= e($f['from']) ?>" min="<?= e(MI_SINCE) ?>" aria-label="<?= e(t('من تاريخ')) ?>"><input type="date" name="to" value="<?= e($f['to']) ?>" min="<?= e(MI_SINCE) ?>" aria-label="<?= e(t('إلى تاريخ')) ?>"></span>
      <label><?= ui_icon('globe', 'w-4 h-4') ?><select name="co" aria-label="<?= e(t('السوق')) ?>"><?= $opt($cos, $f['co']) ?></select></label>
      <?php if ($f['co'] !== ''): $c2 = $cos; unset($c2[''], $c2[$f['co']]); ?><label><?= ui_icon('chart', 'w-4 h-4') ?><select name="vs" aria-label="<?= e(t('قارن بسوق آخر')) ?>"><?= $opt(['' => t('قارن بسوق آخر')] + $c2, $vs) ?></select></label><?php endif; ?>
      <label><?= ui_icon('layers', 'w-4 h-4') ?><select name="sec" aria-label="<?= e(t('القطاع')) ?>"><?= $opt($secs, $f['sec']) ?></select></label>
      <label><?= ui_icon('coins', 'w-4 h-4') ?><select name="cur" aria-label="<?= e(t('العملة')) ?>"><?= $opt(array_map(function ($x) { return $x[0]; }, mi_curs()), $f['cur']) ?></select></label>
      <?php if ($f['co'] || $f['sec'] || $f['per'] !== '30'): ?><a class="mx-clr" data-mx href="<?= e(url('market_index', $f['cur'] !== 'sar' ? ['cur' => $f['cur']] : [])) ?>"><?= ui_icon('x', 'w-3.5 h-3.5') ?><?= e(t('مسح المرشحات')) ?></a><?php endif; ?>
      <button type="button" class="mx-clr" data-save-view><?= ui_icon('star', 'w-3.5 h-3.5') ?><?= e(t('احفظ هذا العرض')) ?></button>
      <span class="mx-rng"><?= e($rgLabel) ?></span>
      <noscript><button class="mx-btn"><?= e(t('تطبيق')) ?></button></noscript>
    </form>
    <?php $views = json_decode((string)setting($vk, ''), true) ?: []; ?>
    <div class="mx-vw" data-views="<?= e((string)json_encode($views, JSON_UNESCAPED_UNICODE)) ?>" data-ask="<?= e(t('اسم العرض')) ?>" data-del="<?= e(t('احذف العرض')) ?>" data-name="<?= e(implode(' · ', array_filter([$f['co'] ? tnd_country_name($f['co'], false) : t('كل الأسواق'), $f['sec'] ? $S[$f['sec']][0] : '', mi_periods()[$f['per']] ?? '']))) ?>"<?= $views ? '' : ' hidden' ?>><?php foreach ($views as $i => $v): ?><span><a data-mx href="<?= e(url('market_index') . ($v['q'] !== '' ? (strpos(url('market_index'), '?') === false ? '?' : '&') . $v['q'] : '')) ?>"><?= e($v['n']) ?></a><button type="button" data-del-view="<?= (int)$i ?>" aria-label="<?= e(t('احذف العرض') . ': ' . $v['n']) ?>">×</button></span><?php endforeach; ?></div>
    <?= $vs !== '' ? $compare($vs) : '' ?>
    <?php $bv = $buyers(); $ov = $official(); $all = $f['co'] === ''; $o2 = !$all && count($D['bk']) >= 3 ? 'bk' : 'soon';
      $nav = ['mx-ov' => t('نظرة عامة'), 'mx-co' => t('الدول'), 'mx-sec' => t('القطاعات')] + ($bv ? ['mx-buy' => t('الجهات')] : []) + ($ov ? ['mx-off' => t('الترسيات الرسمية')] : []) + ['mx-opp' => t('الفرص والعقود'), 'mx-rep' => t('التقارير'), 'mx-how' => t('المنهجية')];
      if (!$all) { $co1 = $nav['mx-co']; unset($nav['mx-co']); $nav = array_slice($nav, 0, -2, true) + ['mx-co' => $co1] + array_slice($nav, -2, null, true); } // في صفحة الدولة تأتي مقارنة الأسواق في آخرها ?>
    <nav class="mx-nav" aria-label="<?= e(t('أقسام الصفحة')) ?>"><?php foreach ($nav as $k => $l): ?><a href="#<?= $k ?>"><?= e($l) ?></a><?php endforeach; ?></nav>

    <?php if ($all): /* الصورة العامة: كل الدول العربية معًا */ ?>
    <div id="mx-ov" class="mx-sec"><?= $kpis() . ($M['n'] ? $opp('fit') : '') . $insights() ?></div>
    <?= $map3() ?>
    <div class="mx-g3 eq"><div class="mx-w2"><?= $countries(12) ?></div><?= $deadlines() ?></div>
    <?= $activity() . $sectors() . $bv ?>
    <div<?= $M['n'] ? '' : ' class="mx-g2"' ?> id="mx-opp"><?= ($M['n'] ? '' : $opp('fit')) . $opp($o2) ?></div>
    <?= $awards(8) ?>
    <?php else: /* صفحة الدولة: مصادرها وما تدعمه بياناتها */ $x = array_values(array_filter([$regions(), $weekday(), $kinds()])); ?>
    <?= $market() ?>
    <div id="mx-ov" class="mx-sec"><?= $kpis() . ($M['n'] ? $opp('fit') : '') . $insights() ?><div class="mx-g3 eq"><div class="mx-w2"><?= $activity() ?></div><?= $deadlines() ?></div></div>
    <?php if (count($x) > 1): ?><div class="<?= count($x) === 3 ? 'mx-g3' : 'mx-g2' ?>"><?= implode('', $x) ?></div><?php endif; ?>
    <?= $sectors() . $bv . $ov ?>
    <div<?= $M['n'] ? '' : ' class="mx-g2"' ?> id="mx-opp"><?= ($M['n'] ? '' : $opp('fit')) . $opp($o2) ?></div>
    <?= $awards(8) ?>
    <div class="mx-g3 eq"><div class="<?= count($x) === 1 ? 'mx-w2' : 'mx-w3' ?>"><?= $countries(6) ?></div><?= count($x) === 1 ? $x[0] : '' ?></div>
    <?php endif; ?>
    <section class="mx-card" id="mx-rep"><header class="mx-h"><div><h2><?= e(t('التقارير الجاهزة')) ?></h2><p><?= e(t('تُبنى من أحدث البيانات لحظة فتحها، وتُطبع أو تُحفظ PDF أو جدولًا')) ?></p></div></header>
      <ul class="mx-rl"><?php $ri = 0; foreach ($reports as $k => [$t1, $t2, $t3, $x, $ic]): ?><li class="<?= ++$ri > 10 ? 'mx-more' : ($ri > 4 ? 'mx-mm' : '') ?>"><a href="<?= e(url('market_index', array_filter(['r' => $k, 'cur' => $f['cur'] === 'sar' ? '' : $f['cur']]))) ?>"><span class="ic"><?= ui_icon($ic, 'w-5 h-5') ?></span><span class="n"><b><?= e($t1) ?></b><small><?= e($t2) ?></small></span><span class="k"><?= e($t3) ?></span><span class="go"><?= e(t('فتح التقرير')) ?></span></a></li><?php endforeach; ?></ul><?php if ($ri > 4): ?><button type="button" class="mx-all<?= $ri > 10 ? '' : ' mob' ?>" data-more><?= e(t('عرض كل التقارير (%s)', $ri)) ?></button><?php endif; ?></section>
    <?php $mc = mm_cfg(); if (in_array($meId, $mc['to'], true)): ?><p class="mx-note mx-out"<?= $mgr ? '' : ' id="mx-mail"' ?>><?= e(t('يصلك تقرير السوق الأسبوعي بالبريد.')) ?> <button type="button" class="mx-lk" data-mout><?= e(t('إيقاف وصوله إليّ')) ?></button></p><?php endif; ?>
    <?php if ($mgr): ?>
    <details class="mx-card mx-ml" id="mx-mail"><summary><span><b><?= e(t('تقرير السوق الأسبوعي بالبريد')) ?></b><small data-mst><?= e(mm_status($mc)) ?></small></span><em data-mon data-t1="<?= e(t('مفعّل')) ?>" data-t0="<?= e(t('متوقف')) ?>" class="<?= $mc['on'] ? 'on' : '' ?>"><?= e($mc['on'] ? t('مفعّل') : t('متوقف')) ?></em></summary>
      <form data-mail data-no-ajax method="post" action="<?= e(url('market_index')) ?>"><input type="hidden" name="rev" value="<?= (int)$mc['rev'] ?>">
        <label class="ck"><input type="checkbox" name="on" value="1"<?= $mc['on'] ? ' checked' : '' ?>><span><?= e(t('أرسل التقرير كل أسبوع')) ?></span></label>
        <fieldset class="w"><legend><?= e(t('من يصله التقرير')) ?></legend><?php foreach (mm_people() as $i => [$n1, $m1]): ?><label class="ck"><input type="checkbox" name="to[]" value="<?= $i ?>"<?= in_array($i, $mc['to'], true) ? ' checked' : '' ?>><span><?= e($n1) ?> <small dir="ltr"><?= e($m1) ?></small></span></label><?php endforeach; ?></fieldset>
        <label><span><?= e(t('يوم الإرسال')) ?></span><select name="day"><?= $opt(mm_days(), (string)$mc['day']) ?></select><small><?= e(t('الساعة 8 صباحًا بتوقيت الشركة')) ?></small></label>
        <label><span><?= e(t('السوق')) ?></span><select name="co"><?= $opt($cos + ($mc['co'] !== '' ? [$mc['co'] => tnd_country_name($mc['co'], false)] : []), $mc['co']) ?></select></label>
        <label><span><?= e(t('القطاع')) ?></span><select name="sec"><?= $opt($secs, $mc['sec']) ?></select></label>
        <label><span><?= e(t('العملة')) ?></span><select name="cur"><?= $opt(array_map(function ($x) { return $x[0]; }, mi_curs()), $mc['cur']) ?></select></label>
        <label><span><?= e(t('لغة التقرير')) ?></span><select name="lang"><?= $opt(['ar' => 'العربية', 'en' => 'English'], $mc['rev'] ? $mc['lang'] : lang()) ?></select></label>
        <div class="b"><button class="mx-btn pri"><?= e(t('حفظ')) ?></button><button type="button" class="mx-btn" data-mtest><?= e(t('أرسل نسخة تجريبية إلى بريدي')) ?></button></div>
      </form></details>
    <?php endif; ?>
    <?= $method() ?>
  </div>
  <link rel="stylesheet" href="assets/home-3d.css?v=<?= asset_v('assets/home-3d.css') ?>">
  <script src="<?= $js ?>?v=<?= asset_v($js) ?>"></script>
<?php });
