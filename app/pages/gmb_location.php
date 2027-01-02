<?php
$err = null;
$z = zernio_or_null($err);

$accounts = [];
$options = [];
$apiError = null;
if ($z) {
    try {
        $accounts = gmb_accounts($z);
        $options = gmb_location_options($z, $accounts);
    } catch (ZernioException $ex) {
        $apiError = gmb_err($ex);
    }
}
$fxd = getenv('UI_FIXTURES'); $fx = $fxd && PHP_SAPI === 'cli-server' && is_file($fxd . '/gmb_location.json') ? json_decode((string)file_get_contents($fxd . '/gmb_location.json'), true) : null;
if ($fx && is_file($fxd . '/gmb_fake_z.php')) $z = require $fxd . '/gmb_fake_z.php'; // اختبارات بس: بيسجّل الكتابات بدل ما يبعتها
if ($fx) { $accounts = $accounts ?: [['id' => 'acc_gmb_demo']]; $options = $fx['locations'] ?? [$fx['location']]; $apiError = null; }
$loc = gmb_pick_location($options);

/** الجزء الذي يعدّله قسم البيانات الأساسية */
function gmb_basic_part($d): array { return [$d['phoneNumbers']['primaryPhone'] ?? '', $d['websiteUri'] ?? '', $d['profile']['description'] ?? '']; }

/** فرع يقدّم طعامًا، بحسب تصنيفاته */
function gmb_is_food(array $cats): bool { return (bool)preg_match('/(?<![a-z])(restaurants?|cafes?|cafeteria|foods?|bakery|pizza|pizzeria|coffee|tea|juice|meals?|diner|bar|bistro|hotels?|cater(ing|er)|desserts?|ice_cream|sweets?|candy|chocolate|donut|burgers?|grill|steak|kebab|shawarma|sandwich|buffet|lounge|brunch|deli)(?![a-z])/', strtolower((string)json_encode($cats))); }

/** أيام العمل: يوم => فترات [['from','to'], ...]. $odd: مواعيد لا تعرضها الصفحة (فترة أطول من يوم) */
function gmb_hours_by_day(array $periods, bool &$odd = false): array
{
    $keys = array_keys(gmb_days()); $by = [];
    foreach ($periods as $p) {
        $d = (string)($p['openDay'] ?? ''); $c = (string)($p['closeDay'] ?? $d);
        $o = gmb_time($p['openTime'] ?? []) ?: '00:00'; $e = gmb_time($p['closeTime'] ?? []) ?: '00:00'; if ($e === '24:00') $e = '00:00';
        $i = array_search($d, $keys, true); if ($i === false) { $odd = true; continue; }
        if ($c !== $d && ($c !== $keys[($i + 1) % 7] || $e > $o)) $odd = true;
        $by[$d][] = ['from' => $o, 'to' => $e];
    }
    foreach ($by as &$l) usort($l, function ($x, $y) { return strcmp($x['from'], $y['from']); });
    return $by;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ajax = !empty($_POST['ajax']);
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $extra = [];
    $done = function (bool $ok, string $msg, string $anchor = '') use ($ajax, $loc, &$extra) {
        if (function_exists('ai_unlock') && $loc) ai_unlock('gmb_' . sha1($loc['key']), (int)ws('id'));
        if ($ajax) { header('Content-Type: application/json; charset=utf-8'); exit(json_encode($ok ? ['ok' => true, 'message' => $msg] + $extra : ['ok' => false, 'error' => $msg] + $extra, JSON_UNESCAPED_UNICODE)); }
        flash($ok ? 'success' : 'error', $msg); redirect(url('gmb_location', $loc ? ['loc' => $loc['key']] : []) . ($anchor !== '' ? '#' . $anchor : ''));
    };
    if (!can('gmb.manage')) $done(false, t('تعديل الفرع يحتاج صلاحية إدارة Google Business.'));
    if (!$z || !$loc) $done(false, $apiError ?: t('لم نتعرف على الفرع المطلوب، فلم يُحفظ شيء. اختر الفرع ثم أعد المحاولة.'));
    if ($ajax && session_status() === PHP_SESSION_ACTIVE) session_write_close(); // القراءة والكتابة في Google قد تطول: بقية تبويبات العضو لا تنتظر
    $anchor = strpos($action, 'action_') === 0 ? 'action_add' : preg_replace('/[^a-z_]/', '', $action);
    $acc = $loc['account']; $lid = $loc['location']; $where = mb_substr($loc['label'], 0, 120);
    $in = function (string $k): string { return is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : ''; };
    $cell = function (string $k, $i, $j = null): string { $v = $_POST[$k][$i] ?? ''; if ($j !== null) $v = is_array($v) ? ($v[$j] ?? '') : ''; return is_string($v) ? trim($v) : ''; };
    // نقرأ النسخة الحالية من Google قبل الكتابة: لو تغيّرت بعد فتح الصفحة، أو لم تُحمّل، لا نحفظ فوقها
    $rd = null;
    // آخر زميل حفظ القسم نفسه لهذا الفرع من المنصة خلال يوم. الفارغ: لا سجل، فقد يكون التعديل من Google نفسها
    $mate = function (string $action) use ($where): string {
        $log = ['basic' => 'gmb.location_update', 'hours' => 'gmb.hours_update', 'special' => 'gmb.special_hours_update', 'attributes' => 'gmb.attributes_update', 'services' => 'gmb.services_update', 'menu' => 'gmb.menu_update', 'action_edit' => 'gmb.place_action_edit'][$action] ?? '';
        try { $q = db()->prepare("SELECT u.id, u.name FROM activity_log a JOIN users u ON u.id = a.user_id WHERE a.workspace_id = ? AND a.action = ? AND a.created_at >= NOW() - INTERVAL 1 DAY AND (a.details = ? OR LEFT(a.details, CHAR_LENGTH(?)) = ?) ORDER BY a.id DESC LIMIT 1"); $w = $where . ' · '; $q->execute([(int)ws('id'), $log, $where, $w, $w]); $u = $q->fetch(PDO::FETCH_ASSOC); }
        catch (Throwable $t) { return ''; }
        return $u && (int)$u['id'] !== (int)(current_user()['id'] ?? 0) ? (string)$u['name'] : '';
    };
    $fresh = function (callable $read, ?callable $part = null) use ($in, &$rd, &$extra, $action, $mate) {
        $rd = [$read, $part];
        Zernio::$noCache = true;
        try { $x = $read(); if (Zernio::$lastStale) throw new ZernioException('stale copy', 503); } catch (ZernioException $ex) { throw new GmbInputException(t('تعذّرت قراءة البيانات الحالية من Google، فلم نحفظ حتى لا تُمسح. حاول مرة أخرى.')); }
        $bs = gmb_base($part ? $part($x) : $x); if (!hash_equals($bs, $in('base'))) { $extra['conflict'] = ['base' => $bs, 'now' => gmb_brief($action, $x), 'by' => $mate($action)]; throw new GmbInputException(t('تغيّرت هذه البيانات على Google بعد أن فتحت الصفحة، فلم نحفظ حتى لا يضيع تغيير غيرك.')); }
        return $x;
    };
    // بصمة ما كتبناه، من قراءة بعد الكتابة وتحت القفل نفسه. إن اختلف المقروء عن المكتوب فلا بصمة، ويظهر التعارض عند الحفظ التالي
    $wrote = function (callable $sig, $want, ?array $rows = null) use (&$rd, &$extra) {
        try { Zernio::$noCache = true; $x = $rd[0](); if (Zernio::$lastStale || json_encode($sig($x), JSON_UNESCAPED_UNICODE) !== json_encode($want, JSON_UNESCAPED_UNICODE)) return; $extra['base'] = gmb_base($rd[1] ? $rd[1]($x) : $x); if ($rows !== null) $extra['rows'] = implode(',', $rows); }
        catch (ZernioException $e) {}
    };
    $okMsg = ''; $warn = ''; $rows = [];
    // نفس التعديل على فروع أخرى مختارة، من الفروع المسموحة للعضو فقط
    $applyAll = function (array $body, string $logKey, string $msg, string $what = '', ?callable $for = null) use ($z, $acc, $lid, $loc, $options, $where, &$okMsg, &$warn, &$extra) {
        gmb_update_location($z, $acc, $lid, $body); log_activity($logKey, $where . ($what !== '' ? ' · ' . $what : ''));
        $want = array_filter((array)($_POST['also'] ?? []), 'is_string'); $ok = 1; $fail = [];
        if ($want) @set_time_limit(300);
        foreach ($options as $o) {
            if (!in_array($o['key'], $want, true) || $o['key'] === $loc['key'] || $o['location'] === '') continue;
            try { gmb_update_location($z, $o['account'], $o['location'], $for ? $for($o) : $body); log_activity($logKey, mb_substr($o['label'], 0, 120)); $ok++; }
            catch (ZernioException $ex) { $extra['failed'][] = $o['key']; $fail[] = $o['label'] . ': ' . gmb_err($ex, true); }
        }
        $okMsg = $ok > 1 ? t('%s - اتحفظ على %s فروع.', $msg, $ok) : $msg;
        if ($fail) $warn = t('ما اتحفظش على الفروع دي:') . ' ' . implode(' · ', $fail);
    };
    $cur = function () use ($in): string {
        $c = strtoupper($in('currency')); if (!preg_match('/^[A-Z]{3}$/', $c)) throw GmbInputException::on(t('اكتب رمز العملة من ثلاثة حروف، مثل SAR.'), 'currency');
        if ($c !== strtoupper($in('currency0')) && !in_array($c, array_merge(array_column(countries(), 'cur'), ['USD', 'EUR', 'GBP', 'TRY', 'INR', 'PKR', 'CHF', 'CAD', 'AUD', 'JPY', 'CNY']), true)) throw GmbInputException::on(t('لا نعرف العملة %s. اكتب رمزًا مثل SAR أو USD.', $c), 'currency'); return $c;
    };
    $actionUri = function () use ($in): string {
        $u = gmb_url($in('uri')); if (mb_strlen($u) > 2000 || !filter_var($u, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $u)) throw GmbInputException::on(t('اكتب رابطًا كاملًا يبدأ بـ https://، بلا مسافات.'), 'uri'); return $u;
    };
    try {
        // المقارنة والكتابة خطوة واحدة لكل فرع: عضوان يحفظان معًا، فينتظر الثاني ثم يرى تغيير الأول
        require_once __DIR__ . '/../ai_jobs.php'; if (!ai_lock('gmb_' . sha1($loc['key']), (int)ws('id'), 25)) throw new GmbInputException(t('زميل يحفظ بيانات هذا الفرع الآن. انتظر لحظات ثم أعد المحاولة.'));
        if ($action === 'basic') {
            $now = $fresh(function () use ($z, $acc, $lid) { return gmb_location_details($z, $acc, $lid); }, 'gmb_basic_part');
            $mask = []; $body = [];
            $phone = $in('phone'); $curPhone = (string)($now['phoneNumbers']['primaryPhone'] ?? '');
            if ($phone !== $curPhone) {
                if ($phone === '') throw GmbInputException::on(t('اكتب رقم الهاتف. لحذف الرقم نهائيًا استخدم صفحة Google Business.'), 'phone');
                if (($ph = ph_e164($phone)) === '') throw GmbInputException::on(t('رقم الهاتف غير صحيح. اكتبه بالصيغة الدولية، مثل +966500000000.'), 'phone');
                $mask[] = 'phoneNumbers.primaryPhone'; $body['phoneNumbers'] = ['primaryPhone' => $ph];
            }
            $web = $in('website'); if ($web !== (string)($now['websiteUri'] ?? '')) $web = gmb_url($web);
            if ($web !== (string)($now['websiteUri'] ?? '')) {
                if ($web !== '' && (!filter_var($web, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $web))) throw GmbInputException::on(t('اكتب رابطًا كاملًا يبدأ بـ https://، بلا مسافات.'), 'website');
                $mask[] = 'websiteUri'; $body['websiteUri'] = $web;
            }
            $desc = str_replace("\r\n", "\n", $in('description'));
            if (mb_strlen($desc) > 750) throw GmbInputException::on(t('الوصف لازم يكون 750 حرف أو أقل.'), 'description');
            if ($desc !== trim((string)($now['profile']['description'] ?? ''))) { $mask[] = 'profile.description'; $body['profile'] = ['description' => $desc]; }
            if (!$mask) throw new GmbInputException(t('لم يتغير شيء حتى يُحفظ.'));
            gmb_update_location($z, $acc, $lid, ['updateMask' => implode(',', $mask)] + $body); // ما تغيّر فقط: لا نعيد مراجعة Google لبيانات لم تتغير
            $chg = []; foreach (['phoneNumbers.primaryPhone' => [t('الهاتف'), $curPhone, $body['phoneNumbers']['primaryPhone'] ?? ''], 'websiteUri' => [t('الموقع'), (string)($now['websiteUri'] ?? ''), $web], 'profile.description' => [t('الوصف'), (string)($now['profile']['description'] ?? ''), $desc]] as $mk => $c) if (in_array($mk, $mask, true)) $chg[] = $c[0] . ': ' . (mb_substr($c[1], 0, 90) ?: '-') . ' ← ' . (mb_substr($c[2], 0, 90) ?: '-');
            log_activity('gmb.location_update', $where . ' · ' . implode(' · ', $chg));
            $want = gmb_basic_part($now); if (isset($body['phoneNumbers'])) $want[0] = $body['phoneNumbers']['primaryPhone']; if (isset($body['websiteUri'])) $want[1] = $web; if (isset($body['profile'])) $want[2] = $desc;
            $ps = function ($d) use ($body) { $b = gmb_basic_part($d); if (isset($body['phoneNumbers'])) $b[0] = (string)ph_e164((string)$b[0]); return $b; }; $wrote($ps, $want);
            $okMsg = t('تم حفظ بيانات الفرع.');
        } elseif ($action === 'hours') {
            $now = $fresh(function () use ($z, $acc, $lid) { return gmb_location_details($z, $acc, $lid); }, function ($d) { return $d['regularHours'] ?? null; });
            $odd = false; gmb_hours_by_day((array)($now['regularHours']['periods'] ?? []), $odd);
            if ($odd) throw new GmbInputException(t('مواعيد هذا الفرع على Google مركّبة ولا تعرضها هذه الصفحة كاملة. عدّلها من Google Business.'));
            $periods = []; $keys = array_keys(gmb_days()); $bad = function (string $x): bool { return !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $x); };
            foreach ($keys as $di => $day) {
                if (empty($_POST['open'][$day])) continue;
                $sh = [];
                foreach (array_slice(array_keys((array)($_POST['from'][$day] ?? [])), 0, 12) as $j) {
                    $o = $cell('from', $day, $j); $c = $cell('to', $day, $j); if ($o === '' && $c === '') continue;
                    if ($bad($o) || $bad($c)) throw GmbInputException::on(t('اكتب مواعيد الفتح والقفل لكل يوم شغال.'), ($bad($o) ? 'from' : 'to') . '[' . $day . '][' . $j . ']');
                    $sh[] = [$o, $c];
                }
                if (!$sh) throw GmbInputException::on(t('اكتب مواعيد الفتح والقفل لكل يوم شغال.'), 'open[' . $day . ']');
                usort($sh, function ($x, $y) { return strcmp($x[0], $y[0]); });
                foreach ($sh as $j => [$o, $c]) {
                    $last = $j === count($sh) - 1;
                    if (!$last && ($c <= $o || $c > $sh[$j + 1][0])) throw GmbInputException::on(t('فترات يوم %s متداخلة. راجع مواعيدها.', gmb_days()[$day]), 'open[' . $day . ']');
                    // الإغلاق بعد منتصف الليل يُسجل على اليوم التالي، و00:00 تعني نهاية اليوم نفسه (24:00)
                    $periods[] = ['openDay' => $day, 'openTime' => gmb_time_obj($o), 'closeDay' => $c <= $o && $c !== '00:00' ? $keys[($di + 1) % 7] : $day, 'closeTime' => gmb_time_obj($c === '00:00' ? '24:00' : $c)];
                }
            }
            if (!$periods && empty($_POST['all_closed'])) throw new GmbInputException(t('كل الأيام مغلقة. أكّد ذلك قبل الحفظ لأن Google سيعرض الفرع بلا مواعيد عمل.'));
            // التداخل بين يومين متتاليين، ومنه من السبت إلى الأحد: الأسبوع كله دقائق على خط واحد
            $wk = []; $mn = function (string $x): int { return (int)substr($x, 0, 2) * 60 + (int)substr($x, 3, 2); };
            foreach (gmb_hours_by_day($periods) as $dk => $l) foreach ($l as $w) { $s0 = array_search($dk, $keys, true) * 1440 + $mn($w['from']); $wk[] = [$s0, $s0 + (($mn($w['to']) - $mn($w['from']) + 1440) % 1440 ?: 1440), $dk]; }
            foreach ($wk as $i => $x) foreach ($wk as $j => $y) if ($i !== $j) foreach ([0, 10080] as $sh) if ($x[0] < $y[1] + $sh && $y[0] + $sh < $x[1]) throw GmbInputException::on(t('مواعيد %s متداخلة مع %s. راجعها.', gmb_days()[$x[2]], gmb_days()[$y[2]]), 'open[' . $x[2] . ']');
            $txt = function (array $by, string $k): string { return implode('، ', array_map(function ($w) { return $w['from'] . '-' . $w['to']; }, $by[$k] ?? [])) ?: t('مغلق'); };
            $h0 = gmb_hours_by_day((array)($now['regularHours']['periods'] ?? [])); $h1 = gmb_hours_by_day($periods); $chg = [];
            foreach ($keys as $k) if (($x = $txt($h0, $k)) !== ($y = $txt($h1, $k))) $chg[] = gmb_days()[$k] . ': ' . $x . ' ← ' . $y;
            $applyAll(['updateMask' => 'regularHours', 'regularHours' => ['periods' => $periods]], 'gmb.hours_update', t('تم حفظ مواعيد العمل.'), implode(' · ', $chg));
            $wrote(function ($d) { $r = gmb_hours_by_day((array)($d['regularHours']['periods'] ?? [])); ksort($r); return $r; }, (function () use ($periods) { $r = gmb_hours_by_day($periods); ksort($r); return $r; })());
        } elseif ($action === 'special') {
            $fresh(function () use ($z, $acc, $lid) { return gmb_location_details($z, $acc, $lid); }, function ($d) { return $d['specialHours'] ?? null; });
            $list = []; $seen = []; $at = [];
            foreach (array_keys((array)($_POST['sp_date'] ?? [])) as $i) {
                $date = $cell('sp_date', $i); if ($date === '') { if (!empty($_POST['sp_closed'][$i]) || $cell('sp_from', $i) !== '' || $cell('sp_to', $i) !== '') throw GmbInputException::on(t('حدّد التاريخ في كل سطر من المواعيد الخاصة، أو أزل السطر.'), 'sp_date[' . $i . ']'); continue; }
                $isD = function (string $x): bool { return (bool)preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $x, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]); };
                if (!$isD($date)) throw GmbInputException::on(t('تاريخ مش صحيح.'), 'sp_date[' . $i . ']');
                $closed = !empty($_POST['sp_closed'][$i]);
                $end = $cell('sp_end', $i); if ($isD($end) && $end < $date) throw GmbInputException::on(t('الفترة تنتهي في %s، أي قبل بدايتها الجديدة. أزل السطر وأضف كل يوم في سطر.', $end), 'sp_date[' . $i . ']'); if (!$isD($end) || $end < $date) $end = $date; // فترة أكثر من يوم تبقى كما هي
                if (isset($seen[$date]) && ($closed || $seen[$date] === 'closed')) throw GmbInputException::on(t('التاريخ %s مكرر، وأحد السطرين مغلق. اترك سطرًا واحدًا.', $date), 'sp_date[' . $i . ']');
                $seen[$date] = $closed ? 'closed' : 'open';
                $p = ['startDate' => gmb_date_obj($date), 'endDate' => gmb_date_obj($end), 'closed' => $closed];
                if (!$closed) {
                    if ($end !== $date) throw GmbInputException::on(t('الفترة التي تمتد لأكثر من يوم يمكن حفظها مغلقة فقط. أضف كل يوم مفتوح في سطر.'), 'sp_date[' . $i . ']');
                    $o = $cell('sp_from', $i); $c = $cell('sp_to', $i);
                    if ($o === '' || $c === '') throw GmbInputException::on(t('حدد مواعيد اليوم الخاص أو علّم إنه مقفول.'), ($o === '' ? 'sp_from[' : 'sp_to[') . $i . ']');
                    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $o) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $c)) throw GmbInputException::on(t('الوقت لازم يكون بالشكل HH:MM'), 'sp_from[' . $i . ']');
                    if ($c <= $o) $p['endDate'] = gmb_date_obj((new DateTime($date))->modify('+1 day')->format('Y-m-d')); // يغلق بعد منتصف الليل
                    $p['openTime'] = gmb_time_obj($o); $p['closeTime'] = gmb_time_obj($c);
                }
                $list[] = $p; $at[] = (string)$i;
            }
            foreach ($list as $i => $x) foreach ($list as $j => $y) if ($i !== $j) {
                $xs = gmb_date_str($x['startDate']); $ys = gmb_date_str($y['startDate']);
                if ($x['closed'] && $ys >= $xs && $ys <= gmb_date_str($x['endDate'])) throw GmbInputException::on(t('التاريخ %s داخل فترة مغلقة في سطر آخر. اترك سطرًا واحدًا.', $ys), 'sp_date[' . $at[$j] . ']');
                if (!$x['closed'] && !$y['closed'] && $xs . gmb_time($x['openTime']) < gmb_date_str($y['endDate']) . gmb_time($y['closeTime']) && $ys . gmb_time($y['openTime']) < gmb_date_str($x['endDate']) . gmb_time($x['closeTime'])) throw GmbInputException::on(t('فترات %s متداخلة. راجع مواعيدها.', $xs), 'sp_date[' . $at[$j] . ']');
            }
            // الفروع الأخرى: الإضافة تبقي أيامها، والاستبدال يعرض ما سيُحذف قبل أي كتابة
            $spOf = function (array $o) use ($z): array { Zernio::$noCache = true; $x = gmb_location_details($z, $o['account'], $o['location']); if (Zernio::$lastStale) throw new ZernioException('stale copy', 503); return (array)($x['specialHours']['specialHourPeriods'] ?? []); };
            $add = $in('sp_mode') !== 'replace'; $want = array_filter((array)($_POST['also'] ?? []), 'is_string');
            if (!$add && $want && empty($_POST['sp_ok'])) {
                @set_time_limit(300); $gone = [];
                foreach ($options as $o) if (in_array($o['key'], $want, true) && $o['key'] !== $loc['key'] && $o['location'] !== '') {
                    try { $l = gmb_special_lost($spOf($o), $list); if ($l) $gone[] = $o['label'] . ': ' . implode('، ', array_slice($l, 0, 12)) . (count($l) > 12 ? ' ' . t('وغيرها: %s', count($l) - 12) : ''); }
                    catch (ZernioException $ex) { $gone[] = $o['label'] . ': ' . t('تعذّرت قراءة مواعيده الحالية'); }
                }
                if ($gone) { $extra['ask'] = t('ستُحذف هذه الأيام من الفروع التالية:') . "\n" . implode("\n", $gone); throw new GmbInputException(t('أكّد حذف الأيام قبل الحفظ.')); }
            }
            $applyAll(['updateMask' => 'specialHours', 'specialHours' => ['specialHourPeriods' => $list]], 'gmb.special_hours_update', t('تم حفظ المواعيد الخاصة.'), '', $add ? function ($o) use ($spOf, $list) { return ['updateMask' => 'specialHours', 'specialHours' => ['specialHourPeriods' => gmb_special_merge($spOf($o), $list)]]; } : null);
            $sp = function (array $l) { $r = array_map(function ($p) { return gmb_date_str($p['startDate'] ?? null) . (!empty($p['closed']) ? '' : gmb_time($p['openTime'] ?? []) . gmb_time($p['closeTime'] ?? [])); }, $l); sort($r); return $r; }; $wrote(function ($d) use ($sp) { return $sp((array)($d['specialHours']['specialHourPeriods'] ?? [])); }, $sp($list));
        } elseif ($action === 'attributes') {
            $now = $fresh(function () use ($z, $acc, $lid) { return gmb_attributes($z, $acc, $lid); });
            $known = []; foreach (gmb_attribute_metadata($z, $acc, $lid) as $k => $m) if (($m['valueType'] ?? '') === 'BOOL') $known[$k] = null;
            foreach ($now as $a) if (($a['valueType'] ?? '') === 'BOOL') $known[preg_replace('#^attributes/#', '', (string)($a['name'] ?? ''))] = !empty($a['values'][0]);
            $attrs = []; $names = [];
            foreach (array_filter((array)($_POST['attr_names'] ?? []), 'is_string') as $n) {
                if (!array_key_exists($n, $known)) continue;
                $v = !empty($_POST['attr'][$n]); if ($v === (bool)$known[$n]) continue; // ما لم يتغير لا يُرسل: كان الحفظ ينشر «لا» لكل خاصية لم تُحدد
                $attrs[] = ['name' => 'attributes/' . $n, 'valueType' => 'BOOL', 'values' => [$v]]; $names[] = $n;
            }
            if (!$names) throw new GmbInputException(t('لم يتغير شيء حتى يُحفظ.'));
            gmb_update_attributes($z, $acc, $lid, $attrs, implode(',', $names));
            log_activity('gmb.attributes_update', $where . ' · ' . mb_substr(implode(',', $names), 0, 150));
            $want = array_column($attrs, 'values', 'name'); ksort($want); $wrote(function ($l) use ($want) { $r = []; foreach ($l as $a) { $k = 'attributes/' . preg_replace('#^attributes/#', '', (string)($a['name'] ?? '')); if (isset($want[$k])) $r[$k] = [!empty($a['values'][0])]; } ksort($r); return $r; }, $want);
            $okMsg = t('تم حفظ الخصائص.');
        } elseif ($action === 'services') {
            $now = $fresh(function () use ($z, $acc, $lid) { return gmb_services($z, $acc, $lid); });
            $items = gmb_parse_services($in('services'), $cur(), $now, $in('src'), strtoupper($in('currency0')), $rows);
            $free = function (array $l): int { return count(array_filter($l, function ($x) { return ($x['freeFormServiceItem']['label']['displayName'] ?? '') !== ''; })); };
            if (!$free($items) && $free((array)$now) && empty($_POST['all_closed'])) throw new GmbInputException(t('ستُحذف كل الخدمات من Google. أكّد الحذف قبل الحفظ.'));
            gmb_update_services($z, $acc, $lid, $items);
            log_activity('gmb.services_update', $where . ' · ' . count($items));
            $wrote('gmb_services_sig', gmb_services_sig($items), $rows);
            $okMsg = t('تم حفظ الخدمات.');
        } elseif ($action === 'menu') {
            $curMenus = $fresh(function () use ($z, $acc, $lid) { return gmb_food_menus($z, $acc, $lid); });
            $cc = $cur(); $menuName = mb_substr($in('menu_name'), 0, 140); if ($menuName === '') throw GmbInputException::on(t('اكتب اسم القائمة.'), 'menu_name');
            $first = gmb_parse_menu($in('menu'), $cc, (array)($curMenus[0] ?? []), $in('src'), strtoupper($in('currency0')), $rows);
            $first['labels'] = $first['labels'] ?? [[]]; $first['labels'][0]['displayName'] = $menuName;
            gmb_update_food_menus($z, $acc, $lid, array_merge([$first], array_slice($curMenus, 1))); // المنيوهات الأخرى تبقى
            log_activity('gmb.menu_update', $where);
            $wrote('gmb_menu_sig', gmb_menu_sig([$first]), $rows);
            $okMsg = t('تم حفظ المنيو.');
        } elseif ($action === 'action_add') {
            $type = $in('type'); $uri = $actionUri();
            if (!isset(gmb_place_action_types()[$type])) throw GmbInputException::on(t('اختار نوع الرابط.'), 'type');
            Zernio::$noCache = true;
            foreach (gmb_place_actions($z, $acc, $lid) as $a) if (($a['placeActionType'] ?? '') === $type && rtrim((string)($a['uri'] ?? ''), '/') === rtrim($uri, '/')) throw GmbInputException::on(t('هذا الرابط مضاف بالفعل.'), 'uri');
            gmb_create_place_action($z, $acc, $lid, $type, $uri);
            log_activity('gmb.place_action_add', $where . ' · ' . $type);
            $okMsg = t('تم إضافة الرابط.');
        } elseif ($action === 'action_edit' || $action === 'action_delete') {
            $name = $in('name');
            if (!hash_equals(gmb_sig('place', $loc['key'], $name), $in('sig'))) throw new GmbInputException(t('لم نتعرف على هذا الرابط. حدّث الصفحة ثم حاول مرة أخرى.'));
            Zernio::$noCache = true; $curUri = null; foreach (gmb_place_actions($z, $acc, $lid) as $a) if (($a['name'] ?? '') === $name) $curUri = (string)($a['uri'] ?? '');
            if ($curUri === null) throw new GmbInputException(t('هذا الرابط لم يعد موجودًا على Google. حدّث الصفحة.'));
            if ($curUri !== $in('was')) { $extra['conflict'] = ['now' => $curUri, 'by' => $mate('action_edit')]; throw new GmbInputException(t('عدّل زميل هذا الرابط بعد أن فتحت الصفحة. حدّث الصفحة وراجعه أولًا.')); }
            if ($action === 'action_edit') { $uri = $actionUri(); gmb_update_place_action($z, $acc, $lid, $name, $uri); $okMsg = t('تم تعديل الرابط.'); }
            else { gmb_delete_place_action($z, $acc, $lid, $name); $okMsg = t('تم حذف الرابط.'); }
            log_activity($action === 'action_edit' ? 'gmb.place_action_edit' : 'gmb.place_action_delete', $where . ' · ' . mb_substr($action === 'action_edit' ? $uri : basename($name), 0, 150));
        } else throw new GmbInputException(t('طلب غير معروف.'));
    } catch (GmbInputException | ZernioException $ex) {
        if ($ex instanceof GmbInputException && $ex->row !== null) $extra['row'] = $ex->row;
        if ($ex instanceof GmbInputException && $ex->field !== null) $extra['field'] = $ex->field;
        // رفض Google لقيمة في البيانات الأساسية: ملاحظتها تسمّي الحقل
        elseif ($action === 'basic' && $ex instanceof ZernioException && in_array((int)$ex->status, [400, 422], true) && preg_match('/(phone_?number|website_?uri|description)/i', str_ireplace('phone_number_in_', '', $ex->getMessage()), $m)) $extra['field'] = ['p' => 'phone', 'w' => 'website', 'd' => 'description'][strtolower($m[1][0])];
        $done(false, gmb_err($ex, true), $anchor);
    }
    if ($warn !== '' && !$ajax) { flash('success', $okMsg); $done(false, $warn, $anchor); }
    if ($warn !== '') $extra['warn'] = $warn; $done(true, $okMsg, $anchor);
}

$d = null;
$attrs = [];
$meta = [];
$services = [];
$menus = [];
$actions = [];
$stale = false;
$verif = null;
$errors = [];
if ($fx) {
    foreach (['d', 'attrs', 'meta', 'services', 'menus', 'actions', 'verif'] as $k) $$k = $fx[$k] ?? ($k === 'd' || $k === 'verif' ? null : []);
} elseif ($z && $loc) {
    $acc = $loc['account'];
    $lid = $loc['location']; $sn = Zernio::$staleN;
    gmb_prefetch($z, $acc, [['gmb-location-details', ['locationId' => $lid ?: null, 'readMask' => GMB_READ_MASK]], ['gmb-verifications', ['locationId' => $lid ?: null]], ['gmb-attributes', ['locationId' => $lid ?: null]], ['gmb-attribute-metadata', ['locationId' => $lid ?: null, 'languageCode' => lang(), 'pageSize' => 200]], ['gmb-services', ['locationId' => $lid ?: null]], ['gmb-place-actions', ['locationId' => $lid ?: null, 'pageSize' => 100]]]);
    try {
        $d = gmb_location_details($z, $acc, $lid);
    } catch (ZernioException $ex) {
        $apiError = gmb_err($ex);
    }
    // الأجزاء التانية: لو واحد فشل نكمل الباقي
    $try = function (string $k, callable $fn) use (&$errors) {
        try { return $fn(); } catch (ZernioException $ex) { $errors[$k] = gmb_err($ex); return null; }
    };
    if ($d !== null) { // بلا التفاصيل لا تُعرض الصفحة، فلا داعي لبقية القراءات
    $verif = $try('verif', function () use ($z, $acc, $lid) { return gmb_verifications($z, $acc, $lid); });
    $attrs = $try('attrs', function () use ($z, $acc, $lid) { return gmb_attributes($z, $acc, $lid); }) ?: [];
    $meta = $try('meta', function () use ($z, $acc, $lid) { return gmb_attribute_metadata($z, $acc, $lid); }) ?: [];
    $services = $try('services', function () use ($z, $acc, $lid) { return gmb_services($z, $acc, $lid); }) ?: [];
    if (gmb_is_food((array)($d['categories'] ?? []))) $menus = $try('menus', function () use ($z, $acc, $lid) { return gmb_food_menus($z, $acc, $lid); }) ?: [];
    $actions = $try('actions', function () use ($z, $acc, $lid) { return gmb_place_actions($z, $acc, $lid); }) ?: [];
    }
    $stale = Zernio::$staleN > $sn;
}

render(t('بيانات الفرع على جوجل'), 'gmb_location', function () use ($z, $accounts, $options, $loc, $d, $attrs, $meta, $services, $menus, $actions, $verif, $errors, $apiError, $stale) {
    if (!$z) { no_api_box(); return; }
    if (!$accounts && !$apiError) { gmb_no_account_box(); return; }
    if ($apiError && !$loc) { ph_error_state($apiError); return; }
    gmb_options_note($options);
    $canEdit = can('gmb.manage');
    // الحقول مقفلة للمشاهد، ولا يُعرض نموذج لقسم لم يُحمّل حتى لا يُحفظ فارغًا فوق بيانات Google
    $open = function () use ($canEdit) { echo '<fieldset class="min-w-0" ' . ($canEdit ? '' : 'disabled') . '>'; };
    $top = function (array $c) { $n = array_count_values($c); arsort($n); return (string)key($n); }; // العملة الأكثر استعمالًا
    $base = function ($data) { echo '<input type="hidden" name="base" value="' . gmb_base($data) . '">'; };

    $hidden = '<input type="hidden" name="loc" value="' . e($loc['key'] ?? '') . '">';
    $location = $d['location'] ?? [];
    $cats = $d['categories'] ?? [];
    $isFood = $menus || gmb_is_food($cats);
    $odd = false; $byDay = gmb_hours_by_day((array)($d['regularHours']['periods'] ?? []), $odd);
    // رفض الربط سبب واحد لكل الأقسام: يُقال مرة في الأعلى
    $relink = gmb_err(new ZernioException('x', 403)); $denied = in_array($relink, $errors, true);
    $err = function (string $k) use ($errors, $relink) {
        if (($errors[$k] ?? '') === $relink) { echo '<p class="text-xs text-ink-500 mb-3">' . e(t('لم تصل بيانات هذا القسم.')) . '</p>'; return; }
        if (!empty($errors[$k])) echo '<p class="text-xs text-red-700 mb-3 rounded-lg bg-red-50 px-3 py-2" role="alert">' . e($errors[$k]) . '</p>';
    };
    $ico = [
        'basic' => 'M3 9l1-5h16l1 5M3 9h18M3 9v11h18V9M9 20v-6h6v6',
        'hours' => 'M12 6v6l4 2m6-2a10 10 0 11-20 0 10 10 0 0120 0z',
        'special' => 'M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z',
        'attributes' => 'M5 13l4 4L19 7',
        'services' => 'M4 6h16M4 12h16M4 18h10',
        'action_add' => 'M13.8 10.2a4 4 0 010 5.6l-3 3a4 4 0 01-5.6-5.6l1.5-1.5m3.5-1.5a4 4 0 010-5.6l3-3a4 4 0 015.6 5.6l-1.5 1.5',
        'menu' => 'M4 4v7a3 3 0 006 0V4M7 4v16m10-16c-2 0-3 2-3 5s1 4 3 4v7',
    ];
    $head = function (string $id, string $title, string $sub = '') use ($ico) {
        echo '<div class="flex items-start gap-3 mb-5"><span class="w-10 h-10 shrink-0 rounded-xl bg-brand-50 text-brand-600 flex items-center justify-center">'
            . '<svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="' . $ico[$id] . '"/></svg></span>'
            . '<div class="min-w-0 flex-1"><h2 id="' . e($id) . '" class="font-bold text-ink-900 scroll-mt-24">' . e($title) . '</h2>'
            . ($sub !== '' ? '<p class="text-xs text-ink-500 mt-0.5">' . e($sub) . '</p>' : '') . '</div>'
            . '<span class="gl-dot hidden w-2.5 h-2.5 mt-2 rounded-full bg-amber-500" role="img" aria-label="' . e(t('فيه تعديلات مش محفوظة')) . '" title="' . e(t('فيه تعديلات مش محفوظة')) . '"></span></div>';
    };
    $saveBtn = function (string $label) use ($canEdit) {
        if (!$canEdit) return;
        echo '<div class="flex justify-end mt-5 pt-4 border-t border-ink-100"><button class="btn-primary">' . e($label) . '</button></div>';
    };
    $vom = $verif['voiceOfMerchantState'] ?? [];
    $verified = !empty($vom['hasVoiceOfMerchant']) || (!$verif && !empty($location['isVerified']));
    $verUnknown = !$verified && !empty($errors['verif']);
    $pending = !empty($vom['verify']['hasPendingVerification']);
    $title = $d['title'] ?? ($loc['label'] ?? '');
    $initial = mb_substr(trim($title) ?: '?', 0, 1);
    $splitLabel = function (string $l) { $p = explode(' · ', $l, 2); return [$p[0], $p[1] ?? '']; };
    $otherLocs = array_values(array_filter($options, function ($o) use ($loc) { return $o['key'] !== $loc['key'] && $o['location'] !== ''; }));
    $also = function (string $what) use ($otherLocs, $splitLabel) {
        if (!$otherLocs || !can('gmb.manage')) return;
        ?>
        <div class="gl-also mt-5 rounded-xl border border-ink-200">
          <button type="button" aria-expanded="false" class="gl-also-t w-full flex items-center gap-2 px-4 py-3 text-sm text-start">
            <svg class="w-4 h-4 text-brand-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12M8 12h12M8 17h12M4 7h.01M4 12h.01M4 17h.01"/></svg>
            <span class="font-medium text-ink-800"><?= e(t('طبّق نفس المواعيد على فروع تانية')) ?></span>
            <span class="gl-also-n rounded-full bg-brand-600 text-white text-xs px-2 py-0.5" style="display:none"></span>
            <svg class="gl-also-c w-4 h-4 text-ink-400 ms-auto transition-transform" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M19 9l-7 7-7-7"/></svg>
          </button>
          <div class="gl-also-b px-4 pb-4" style="display:none">
            <div class="flex flex-wrap items-center gap-2 mb-3">
              <input type="search" class="gl-also-q input !mt-0 !py-1.5 flex-1 min-w-[10rem] text-sm" placeholder="<?= e(t('دوّر على فرع بالاسم أو العنوان...')) ?>" aria-label="<?= e(t('دوّر على فرع بالاسم أو العنوان...')) ?>">
              <button type="button" class="gl-also-all text-xs link"><?= e(t('اختار الكل')) ?></button>
              <button type="button" class="gl-also-none text-xs link"><?= e(t('شيل الكل')) ?></button>
            </div>
            <div class="gl-also-l flex flex-wrap gap-2 max-h-56 overflow-y-auto p-0.5"></div>
            <?php if ($what === 'special'): ?><div class="mt-3 flex flex-wrap gap-4 text-sm" role="radiogroup" aria-label="<?= e(t('طريقة التطبيق')) ?>">
              <label class="inline-flex items-center gap-2 min-h-[32px] cursor-pointer"><input type="radio" name="sp_mode" value="add" checked> <?= e(t('أضف إلى مواعيدها')) ?></label>
              <label class="inline-flex items-center gap-2 min-h-[32px] cursor-pointer"><input type="radio" name="sp_mode" value="replace"> <?= e(t('استبدل مواعيدها كلها')) ?></label>
            </div><?php endif; ?>
            <p class="text-xs <?= $what === 'special' ? 'text-ink-500' : 'text-amber-700' ?> mt-3"><?= e($what === 'special' ? t('عند الإضافة تبقى الأيام الأخرى في كل فرع. وعند الاستبدال نعرض عليك الأيام التي ستُحذف قبل الحفظ.') : t('مواعيد العمل الحالية للفروع المختارة هتتمسح وتتبدل باللي هنا بالظبط.')) ?></p>
          </div>
        </div>
        <?php
    };
    ?>
    <?php if (is_string($_GET['loc'] ?? null) && $_GET['loc'] !== '' && $loc && $loc['key'] !== $_GET['loc']): ?><p class="mb-4 rounded-xl border border-amber-200 bg-amber-50 text-amber-900 p-3 text-sm" role="status"><?= e(t('لم نجد الفرع المطلوب. المعروض الآن: %s', $loc['label'])) ?></p><?php endif; ?>
    <?php if ($stale): ?><p class="mb-4 rounded-xl border border-amber-200 bg-amber-50 text-amber-900 p-3 text-sm" role="status"><?= e(t('Google لا يستجيب الآن، وما تراه نسخة محفوظة من قبل. انتظر حتى يعود قبل التعديل، لأن الحفظ سيُرفض.')) ?></p><?php endif; ?>
    <?php /* ================= الهيدر + مبدّل الفروع ================= */ ?>
      <div class="ui-head">
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="break-words"><?= e($title) ?></h2>
            <?php if ($d): ?>
              <?php if ($verified): ?><span class="inline-flex items-center gap-1 rounded-full bg-lime-50 text-lime-700 text-xs px-2.5 py-1 whitespace-nowrap"><svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.7-9.3a1 1 0 00-1.4-1.4L9 10.6 7.7 9.3a1 1 0 00-1.4 1.4l2 2a1 1 0 001.4 0l4-4z" clip-rule="evenodd"/></svg><?= e(t('متحقق ومنشور')) ?></span>
              <?php elseif ($verUnknown): ?><span class="rounded-full bg-ink-100 text-ink-600 text-xs px-2.5 py-1"><?= e(t('تعذّرت معرفة حالة التحقق')) ?></span>
              <?php elseif ($pending): ?><a href="#verif" class="rounded-full bg-amber-50 text-amber-700 text-xs px-2.5 py-1"><?= e(t('في انتظار التحقق')) ?></a>
              <?php else: ?><a href="#verif" class="rounded-full bg-red-50 text-red-700 text-xs px-2.5 py-1"><?= e(t('مش متحقق')) ?></a><?php endif; ?>
              <span id="gl-open" class="rounded-full text-xs px-2.5 py-1 hidden"></span>
            <?php endif; ?>
          </div>
          <p><?= e(implode(' · ', array_filter([$cats['primaryCategory']['displayName'] ?? '', $splitLabel($loc['label'] ?? '')[1]]))) ?></p>
        </div>
        <?php gmb_switcher($options, $loc, 'gmb_location'); ?>
      </div>
      <?php if ($d): $maps = ph_https($location['mapsUri'] ?? ''); $revUrl = ph_https($location['reviewUrl'] ?? ''); ?>
      <div class="mb-5 flex flex-wrap gap-2 text-sm">
        <?php if ($maps !== ''): ?><a class="btn-ghost !py-1.5" href="<?= e($maps) ?>" target="_blank" rel="noopener"><?= e(t('على الخريطة ↗')) ?></a><?php endif; ?>
        <?php if ($revUrl !== ''): ?><button type="button" id="gl-copy-review" class="btn-ghost !py-1.5"><?= e(t('انسخ رابط التقييم')) ?></button><?php endif; ?>
        <?php if (can('gmb.media')): ?><a class="btn-ghost !py-1.5" href="<?= e(url('gmb_media', ['loc' => $loc['key']])) ?>"><?= e(t('الصور')) ?></a><?php endif; ?>
        <?php if (can('gmb.reviews')): ?><a class="btn-ghost !py-1.5" href="<?= e(url('gmb_reviews', ['loc' => $loc['key']])) ?>"><?= e(t('التقييمات')) ?></a><?php endif; ?>
      </div>
      <?php endif; ?>
    <?php if (!$d) { ph_error_state($apiError ?: t('لم تصل بيانات هذا الفرع من Google.')); return; } ?>
    <?php if ($denied): ?><div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 text-amber-900 p-3 text-sm flex flex-wrap items-center gap-3" role="alert"><span class="me-auto"><?= e($relink) ?></span><?php if (can('accounts.manage')): ?><a class="btn-ghost !py-1.5" href="<?= e(url('accounts')) ?>"><?= e(t('أعد الربط')) ?></a><?php endif; ?></div><?php endif; ?>
    <?php if (!$canEdit): ?><p class="rounded-xl bg-ink-50 border border-ink-200 p-3 text-sm text-ink-700 mb-4"><?= e(t('تشاهد بيانات الفرع فقط. التعديل يحتاج صلاحية إدارة Google Business.')) ?></p><?php endif; ?>

    <div class="grid lg:grid-cols-[minmax(0,1fr)_340px] gap-6 items-start">
      <div id="gl-main" class="space-y-6 min-w-0">

      <?php if (!$verified && !$verUnknown): ?>
      <div id="verif" class="rounded-2xl border <?= $pending ? 'border-amber-200 bg-amber-50/60' : 'border-red-200 bg-red-50/60' ?> p-5">
        <div class="font-bold text-ink-900 mb-2"><?= e($pending ? t('في انتظار التحقق') : t('الفرع مش متحقق')) ?></div>
        <?php if ($pending): ?>
          <p class="text-sm text-ink-700"><?= e(t('فيه طلب تحقق مفتوح. لو اخترت التحقق بالبريد، استنى الكارت اللي فيه الكود (ممكن ياخد لحد 14 يوم)، ولو بالتليفون أو الإيميل هيوصلك كود. دخّل الكود من حساب Google Business Profile.')) ?></p>
        <?php else: ?>
          <ol class="text-sm text-ink-700 list-decimal ps-5 space-y-1">
            <li><?= e(t('افتح Google Business بالحساب المربوط نفسه.')) ?> <a class="link" href="https://business.google.com/locations" target="_blank" rel="noopener"><?= e(t('فتح Google Business')) ?></a></li>
            <li><?= e(t('اختار الفرع ودوس "Verify" (تحقق).')) ?></li>
            <li><?= e(t('اختار طريقة التحقق المتاحة (فيديو، تليفون، إيميل، أو بريد) وكمل الخطوات.')) ?></li>
            <li><?= e(t('بعد ما التحقق يكتمل، الحالة هنا هتتحدث لوحدها.')) ?></li>
          </ol>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <?php /* ---------- البيانات الأساسية ---------- */ ?>
      <form method="post" class="card p-6" data-gl="basic">
        <?php $head('basic', t('البيانات الأساسية'), t('اللي الناس بتشوفه أول ما تلاقيك على جوجل')); ?>
        <?= csrf_field() ?><?= $hidden ?><input type="hidden" name="action" value="basic"><?php $base(gmb_basic_part($d)); $open(); ?>
        <div class="grid sm:grid-cols-2 gap-4">
          <label class="block"><span class="label"><?= e(t('التليفون')) ?></span>
            <input name="phone" data-phone="any" <?= !empty($d['phoneNumbers']['primaryPhone']) ? 'data-phone-req' : '' ?> class="input" dir="ltr" value="<?= e($d['phoneNumbers']['primaryPhone'] ?? '') ?>"></label>
          <label class="block"><span class="label"><?= e(t('الموقع الإلكتروني')) ?></span>
            <input name="website" type="url" class="input" dir="ltr" value="<?= e($d['websiteUri'] ?? '') ?>" placeholder="https://"></label>
        </div>
        <label class="block mt-4"><span class="label"><?= e(t('الوصف')) ?></span>
          <textarea data-ai="wa_about,improve" name="description" rows="5" maxlength="750" class="input"><?= e($d['profile']['description'] ?? '') ?></textarea></label>
        <div class="mt-4 rounded-xl bg-ink-50 p-3 text-sm flex flex-wrap items-center gap-x-6 gap-y-2">
          <div><span class="text-xs text-ink-500 block"><?= e(t('اسم النشاط')) ?></span><span class="font-medium text-ink-900"><?= e($d['title'] ?? '') ?></span></div>
          <div class="flex flex-wrap items-center gap-1">
            <span class="text-xs text-ink-500 w-full"><?= e(t('التصنيفات')) ?></span>
            <?php if (!empty($cats['primaryCategory'])): ?><span class="rounded-full bg-brand-600 text-white text-xs px-2.5 py-0.5"><?= e($cats['primaryCategory']['displayName'] ?? $cats['primaryCategory']['name'] ?? '') ?></span><?php endif; ?>
            <?php foreach ($cats['additionalCategories'] ?? [] as $c): ?><span class="rounded-full bg-white border border-ink-200 text-xs px-2.5 py-0.5"><?= e($c['displayName'] ?? $c['name'] ?? '') ?></span><?php endforeach; ?>
            <?php if (!$cats): ?><span class="text-ink-500">-</span><?php endif; ?>
          </div>
          <p class="text-[11px] text-ink-500 w-full"><?= e(t('الاسم والتصنيفات بيتعدلوا من Google Business Profile لأنهم محتاجين مراجعة جوجل.')) ?></p>
        </div>
        <?php $saveBtn(t('حفظ')); ?></fieldset>
      </form>

      <?php /* ---------- مواعيد العمل ---------- */ ?>
      <form method="post" class="card p-6" data-gl="hours">
        <?php $head('hours', t('مواعيد العمل'), t('دوس على المفتاح عشان تفتح أو تقفل اليوم')); ?>
        <?= csrf_field() ?><?= $hidden ?><input type="hidden" name="action" value="hours"><?php $base($d['regularHours'] ?? null); ?>
        <?php if ($odd): ?><p class="text-sm rounded-xl bg-amber-50 border border-amber-200 text-amber-900 p-3 mb-4"><?= e(t('مواعيد هذا الفرع على Google مركّبة ولا تعرضها هذه الصفحة كاملة. عدّلها من Google Business.')) ?></p><?php endif; ?>
        <fieldset class="min-w-0" <?= $canEdit && !$odd ? '' : 'disabled' ?>>
        <div id="gl-presets" class="flex flex-wrap items-center gap-1.5 mb-4"></div>
        <div class="divide-y divide-ink-100">
          <?php foreach (gmb_week() as $day => $label): $ps = $byDay[$day] ?? []; $rows = $ps ?: [['from' => '09:00', 'to' => '17:00']]; ?>
            <div role="group" aria-label="<?= e($label) ?>" class="gl-day group flex flex-wrap items-center gap-x-3 gap-y-2 py-2.5" data-day="<?= e($day) ?>">
              <label class="relative inline-flex items-center gap-3 w-32 cursor-pointer select-none">
                <input type="checkbox" role="switch" name="open[<?= $day ?>]" value="1" class="peer sr-only" <?= $ps ? 'checked' : '' ?>>
                <span class="relative w-10 h-6 shrink-0 rounded-full bg-ink-200 peer-checked:bg-brand-600 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-300 transition-colors after:content-[''] after:absolute after:top-1 after:start-1 after:w-4 after:h-4 after:rounded-full after:bg-white after:shadow after:transition-all peer-checked:after:start-5"></span>
                <span class="text-sm font-medium text-ink-800"><?= e($label) ?></span>
              </label>
              <span class="gl-times flex flex-col gap-1.5">
                <?php foreach ($rows as $j => $w): ?>
                <span class="gl-shift flex items-center gap-1.5">
                  <input type="time" name="from[<?= $day ?>][<?= $j ?>]" aria-label="<?= e($label . ' - ' . t('يفتح')) ?>" class="input !mt-0 !py-1.5" style="width:7.6rem;padding-inline:.5rem" value="<?= e($w['from']) ?>">
                  <span class="text-ink-500">-</span>
                  <input type="time" name="to[<?= $day ?>][<?= $j ?>]" aria-label="<?= e($label . ' - ' . t('يغلق')) ?>" class="input !mt-0 !py-1.5" style="width:7.6rem;padding-inline:.5rem" value="<?= e($w['to']) ?>">
                  <button type="button" class="gl-shift-del w-8 h-8 rounded-lg text-ink-500 hover:bg-red-50 hover:text-red-700 <?= $j ? '' : 'invisible' ?>" aria-label="<?= e(t('إزالة هذه الفترة')) ?>">✕</button>
                </span>
                <?php endforeach; ?>
              </span>
              <button type="button" aria-label="<?= e(t('+ فترة ثانية') . ' - ' . $label) ?>" class="gl-shift-add text-xs text-brand-700 hover:underline min-h-[32px]"><?= e(t('+ فترة ثانية')) ?></button>
              <span class="gl-tag text-xs text-ink-500"></span>
              <button type="button" aria-label="<?= e(t('انسخ لكل الأيام') . ' - ' . $label) ?>" class="gl-copy ms-auto min-h-[32px] text-xs text-brand-700 hover:underline transition"><?= e(t('انسخ لكل الأيام')) ?></button>
              <div class="gl-bar w-full h-1.5 rounded-full bg-ink-100 relative overflow-hidden" dir="ltr"></div>
            </div>
          <?php endforeach; ?>
        </div>
        <?php $also('hours'); ?>
        <div class="flex justify-end mt-5 pt-4 border-t border-ink-100 items-center gap-3"><span class="gl-week text-xs text-ink-500 me-auto"></span><?php if ($canEdit && !$odd): ?><button class="btn-primary"><?= e(t('حفظ المواعيد')) ?></button><?php endif; ?></div></fieldset>
      </form>

      <?php /* ---------- المواعيد الخاصة ---------- */
      $sp = $d['specialHours']['specialHourPeriods'] ?? [];
      $sp[] = [];
      ?>
      <form method="post" class="card p-6" data-gl="special">
        <?php $head('special', t('مواعيد خاصة (أجازات ومناسبات)'), t('الأيام اللي مواعيدها مختلفة عن العادي - جوجل بيعرضها للناس بدل المواعيد العادية')); ?>
        <?= csrf_field() ?><?= $hidden ?><input type="hidden" name="action" value="special"><?php $base($d['specialHours'] ?? null); $open(); $t24 = function ($x) { $x = gmb_time($x); return $x === '24:00' ? '00:00' : $x; }; ?>
        <div class="space-y-2" id="gl-sp">
          <?php foreach ($sp as $i => $p): ?>
            <div class="gl-sp flex flex-wrap items-center gap-2 rounded-xl border border-ink-200 p-2.5">
              <input type="date" name="sp_date[<?= $i ?>]" aria-label="<?= e(t('التاريخ')) ?>" class="input !mt-0 !w-40 !py-1.5" value="<?= e(gmb_date_str($p['startDate'] ?? null)) ?>"><?php $sd0 = gmb_date_str($p['startDate'] ?? null); $ed0 = gmb_date_str($p['endDate'] ?? null); if ($ed0 !== '' && $ed0 !== $sd0 && !empty($p['closed'])) : ?><input type="hidden" name="sp_end[<?= $i ?>]" value="<?= e($ed0) ?>"><span class="gl-sp-end text-[11px] text-ink-500"><?= e(t('حتى %s', $ed0)) ?></span><?php endif; ?>
              <label class="cursor-pointer"><input type="checkbox" name="sp_closed[<?= $i ?>]" value="1" class="peer sr-only" <?= !empty($p['closed']) ? 'checked' : '' ?>><span class="inline-block rounded-full border border-ink-200 px-3 py-1 text-xs peer-checked:bg-red-600 peer-checked:border-red-600 peer-checked:text-white transition"><?= e(t('مقفول')) ?></span></label>
              <input type="time" name="sp_from[<?= $i ?>]" aria-label="<?= e(t('يفتح')) ?>" class="input !mt-0 !py-1.5" style="width:7.6rem;padding-inline:.5rem" value="<?= e(isset($p['openTime']) ? $t24($p['openTime']) : (empty($p['closed']) && $p ? '00:00' : '')) ?>">
              <span class="text-ink-500">-</span>
              <input type="time" name="sp_to[<?= $i ?>]" aria-label="<?= e(t('يغلق')) ?>" class="input !mt-0 !py-1.5" style="width:7.6rem;padding-inline:.5rem" value="<?= e(isset($p['closeTime']) ? $t24($p['closeTime']) : (empty($p['closed']) && $p ? '00:00' : '')) ?>">
              <button type="button" class="gl-sp-del ms-auto w-8 h-8 rounded-lg text-ink-500 hover:bg-red-50 hover:text-red-700" title="<?= e(t('شيل')) ?>" aria-label="<?= e(t('شيل')) ?>">✕</button>
            </div>
          <?php endforeach; ?>
        </div>
        <div id="gl-hol" class="mt-3 flex flex-wrap gap-1.5"></div>
        <?php $also('special'); ?>
        <?php $saveBtn(t('حفظ المواعيد الخاصة')); ?></fieldset>
      </form>

      <?php /* ---------- الخصائص ---------- */ ?>
      <form method="post" class="card p-6" data-gl="attributes">
        <?php $head('attributes', t('خصائص النشاط'), t('دوس على الخاصية عشان تفعّلها - بتظهر للناس كعلامات على ملفك')); ?>
        <?php $err('attrs'); $err('meta'); ?>
        <?= csrf_field() ?><?= $hidden ?><input type="hidden" name="action" value="attributes"><?php $base($attrs); $open(); $attrBad = !empty($errors['attrs']) || !empty($errors['meta']); ?>
        <?php
        $current = [];
        foreach ($attrs as $a) $current[preg_replace('#^attributes/#', '', (string)($a['name'] ?? ''))] = $a;
        $bools = [];
        foreach ($meta as $k => $m) if (($m['valueType'] ?? '') === 'BOOL') $bools[$k] = $m;
        foreach ($current as $k => $a) if (($a['valueType'] ?? '') === 'BOOL' && !isset($bools[$k])) $bools[$k] = ['displayName' => ucfirst(str_replace('_', ' ', $k))];
        if ($attrBad) $bools = [];
        $others = array_filter($current, function ($a) { return ($a['valueType'] ?? '') !== 'BOOL'; });
        ?>
        <?php if (!$bools && !$others && !$attrBad): ?><p class="text-sm text-ink-500"><?= e(t('مفيش خصائص متاحة للتصنيف ده.')) ?></p><?php endif; ?>
        <?php $grp = []; foreach ($bools as $k => $m) $grp[trim((string)($m['groupDisplayName'] ?? ''))][$k] = $m; if (isset($grp['']) && count($grp) > 1) { $x = $grp['']; unset($grp['']); $grp[''] = $x; } ?>
        <div id="gl-attrs" class="max-h-80 overflow-y-auto p-0.5"><?php foreach ($grp as $gn => $gl): $gn = (string)$gn; ?><div class="gl-ag"<?= count($grp) > 1 ? ' role="group" aria-label="' . e($gn !== '' ? $gn : t('أخرى')) . '"' : '' ?>><?php if (count($grp) > 1): ?><h4 class="text-sm font-semibold text-ink-900 mb-2"><?= e($gn !== '' ? $gn : t('أخرى')) ?></h4><?php endif; ?><div class="flex flex-wrap gap-2">
          <?php foreach ($gl as $k => $m): $on = !empty($current[$k]['values'][0]); ?>
            <label class="gl-attr cursor-pointer select-none"><input type="hidden" name="attr_names[]" value="<?= e($k) ?>"><input type="checkbox" name="attr[<?= e($k) ?>]" value="1" class="peer sr-only" <?= $on ? 'checked' : '' ?>>
              <span class="inline-flex items-center gap-1.5 rounded-full border border-ink-200 bg-white px-3.5 py-1.5 text-sm text-ink-700 hover:border-brand-400 peer-checked:bg-brand-600 peer-checked:border-brand-600 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-brand-300 transition"><?= e($m['displayName'] ?? $k) ?></span></label>
          <?php endforeach; ?></div></div><?php endforeach; ?>
        </div>
        <?php foreach ($others as $k => $a): ?>
          <p class="text-xs text-ink-500 mt-2"><?= e($meta[$k]['displayName'] ?? $k) ?>: <?= e(implode(', ', array_map(function ($v) use ($meta, $k) { foreach ((array)($meta[$k]['valueMetadata'] ?? []) as $vm) if (($vm['value'] ?? null) === $v && ($vm['displayName'] ?? '') !== '') return (string)$vm['displayName']; return is_scalar($v) ? (is_bool($v) ? ($v ? t('نعم') : t('لا')) : (string)$v) : ''; }, array_merge($a['values'] ?? [], $a['repeatedEnumValue']['setValues'] ?? [], array_column($a['uriValues'] ?? [], 'uri'))))) ?></p>
        <?php endforeach; ?>
        <?php if ($others): ?><p class="text-[11px] text-ink-500 mt-1"><?= e(t('تُعدَّل هذه الخصائص من Google Business.')) ?></p><?php endif; ?>
        <?php if ($bools) $saveBtn(t('حفظ الخصائص')); ?></fieldset>
      </form>

      <?php /* ---------- الخدمات ---------- */
      $lines = [];
      $structured = [];
      $currency = cx('cur');
      $srcs = []; $curs = [];
      foreach ($services as $svi => $s) {
          if (!empty($s['structuredServiceItem']['serviceTypeId'])) { $structured[] = $s['structuredServiceItem']['serviceTypeId']; continue; }
          $name = $s['freeFormServiceItem']['label']['displayName'] ?? '';
          if ($name === '') continue;
          if (!empty($s['price']['currencyCode'])) $curs[] = $s['price']['currencyCode']; $srcs[] = $svi;
          $pr = gmb_money($s['price'] ?? null);
          $lines[] = str_replace(["\r", "\n"], ' ', $name) . ($pr !== '' ? ' | ' . $pr : '');
      }
      if ($curs) $currency = $top($curs);
      ?>
      <form method="post" class="card p-6" data-gl="services">
        <?php $head('services', t('الخدمات'), t('الخدمات وأسعارها بتظهر في تبويب الخدمات على ملفك')); ?>
        <?php $err('services'); if (empty($errors['services'])): ?>
        <?= csrf_field() ?><?= $hidden ?><input type="hidden" name="action" value="services"><input type="hidden" name="src" value="<?= e(implode(',', $srcs)) ?>"><input type="hidden" name="currency0" value="<?= e($currency) ?>"><?php $base($services); $open(); ?>
        <?php if ($structured): ?><p class="text-xs text-ink-500 mb-3"><?= e(t('%s خدمة من قايمة جوجل الجاهزة هتفضل زي ما هي.', count($structured))) ?></p><?php endif; ?>
        <?php if (count(array_unique($curs)) > 1): ?><p class="text-xs text-amber-700 mb-3"><?= e(t('الأسعار هنا بأكثر من عملة: %s. كل سعر يبقى بعملته، وتغيير خانة العملة يوحّدها كلها.', implode('، ', array_unique($curs)))) ?></p><?php endif; ?>
        <textarea name="services" aria-label="<?= e(t('الخدمات')) ?>" rows="7" class="input font-mono text-sm" data-rows="<?= e(t('اسم الخدمة')) ?>|<?= e(t('السعر')) ?>" placeholder="<?= e(t('خدمة واحدة في كل سطر: اسم الخدمة | السعر')) ?>"><?= e(implode("\n", $lines)) ?></textarea>
        <div class="flex justify-end items-center gap-3 mt-5 pt-4 border-t border-ink-100">
          <label class="text-sm me-auto flex items-center gap-2"><?= e(t('العملة')) ?> <input name="currency" required pattern="[A-Za-z]{3}" title="<?= e(t('اكتب رمز العملة من ثلاثة حروف، مثل SAR.')) ?>" class="input !mt-0 !w-20 !py-1.5" dir="ltr" maxlength="3" value="<?= e($currency) ?>"></label>
          <?php if ($canEdit): ?><button class="btn-primary"><?= e(t('حفظ الخدمات')) ?></button><?php endif; ?>
        </div></fieldset><?php endif; ?>
      </form>

      <?php /* ---------- روابط الحجز والطلب ---------- */ $types = gmb_place_action_types(); ?>
      <div id="gl-acts" class="card p-6" data-gl="actions" data-count="<?= count($actions) ?>">
        <?php $head('action_add', t('روابط الحجز والطلب'), t('زراير "احجز" و"اطلب" اللي بتظهر على ملفك وبتودّي لموقعك')); ?>
        <?php $err('actions'); ?>
        <div class="space-y-2 mb-4">
          <?php if (!$actions && empty($errors['actions'])): ?><div class="ds-state"><div class="ds-state-text"><?= e(t('مفيش روابط لسه. ضيف رابط حجز أو طلب عشان العميل يتحول لعميل فعلي من جوجل مباشرة.')) ?></div></div><?php endif; ?>
          <?php foreach ($actions as $a): $asig = gmb_sig('place', $loc['key'], (string)($a['name'] ?? '')); $aEdit = $canEdit && ($a['isEditable'] ?? true) !== false; ?>
            <div class="gl-act flex flex-wrap items-center gap-2 rounded-xl border border-ink-200 p-2.5">
              <span class="rounded-full bg-brand-50 text-brand-700 text-xs px-2.5 py-1"><?= e($types[$a['placeActionType'] ?? ''] ?? t('رابط آخر')) ?></span>
              <?php if (!$aEdit): ?><bdi dir="ltr" class="text-sm text-ink-700 truncate min-w-0 flex-1"><?= e($a['uri'] ?? '') ?></bdi></div><?php continue; endif; ?>
              <form method="post" class="flex flex-1 gap-2 min-w-0">
                <?= csrf_field() ?><?= $hidden ?><input type="hidden" name="action" value="action_edit"><input type="hidden" name="name" value="<?= e($a['name'] ?? '') ?>"><input type="hidden" name="sig" value="<?= e($asig) ?>"><input type="hidden" name="was" value="<?= e($a['uri'] ?? '') ?>">
                <input name="uri" type="url" aria-label="<?= e(t('الرابط')) ?>" class="input !mt-0 !py-1.5 flex-1 min-w-0" dir="ltr" value="<?= e($a['uri'] ?? '') ?>" required>
                <button class="btn-ghost !py-1.5"><?= e(t('حفظ')) ?></button>
              </form>
              <form method="post" data-confirm="<?= e(t('حذف الرابط ده؟')) ?>">
                <?= csrf_field() ?><?= $hidden ?><input type="hidden" name="action" value="action_delete"><input type="hidden" name="name" value="<?= e($a['name'] ?? '') ?>"><input type="hidden" name="sig" value="<?= e($asig) ?>"><input type="hidden" name="was" value="<?= e($a['uri'] ?? '') ?>">
                <button class="w-8 h-8 rounded-lg text-ink-500 hover:bg-red-50 hover:text-red-700" title="<?= e(t('حذف')) ?>" aria-label="<?= e(t('حذف')) ?>">✕</button>
              </form>
            </div>
          <?php endforeach; ?>
        </div>
        <?php if ($canEdit): ?><form method="post" class="flex flex-wrap gap-2 items-center rounded-xl bg-ink-50 p-3">
          <?= csrf_field() ?><?= $hidden ?><input type="hidden" name="action" value="action_add">
          <select name="type" aria-label="<?= e(t('نوع الرابط')) ?>" class="input !mt-0 !w-auto !py-1.5" required>
            <?php foreach ($types as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?>
          </select>
          <input name="uri" type="url" class="input !mt-0 !py-1.5 flex-1 min-w-[12rem]" dir="ltr" placeholder="https://" aria-label="<?= e(t('الرابط')) ?>" required>
          <button class="btn-primary"><?= e(t('إضافة')) ?></button>
        </form><?php endif; ?>
      </div>

      <?php /* ---------- المنيو ---------- */
      if ($isFood):
          $mlines = [];
          $menuName = '';
          $mcur = cx('cur'); $msrc = []; $mcurs = [];
          foreach (array_slice($menus, 0, 1) as $m) {
              $menuName = $m['labels'][0]['displayName'] ?? '';
              foreach (array_values($m['sections'] ?? []) as $si => $s) {
                  $sn = $s['labels'][0]['displayName'] ?? ''; if ($sn === '') continue;
                  foreach (array_values($s['items'] ?? []) as $ii => $it) { if (($it['labels'][0]['displayName'] ?? '') === '') continue; $msrc[] = $si . '.' . $ii;
                      $pr = $it['attributes']['price'] ?? null;
                      if (!empty($pr['currencyCode'])) $mcurs[] = $pr['currencyCode'];
                      $ps = gmb_money($pr);
                      $mlines[] = str_replace(["\r", "\n"], ' ', $sn . ' | ' . ($it['labels'][0]['displayName'] ?? '')) . ($ps !== '' ? ' | ' . $ps : '');
                  }
              }
          }
          if ($mcurs) $mcur = $top($mcurs);
      ?>
      <form method="post" class="card p-6" data-gl="menu">
        <?php $head('menu', t('منيو الأكل'), t('الأصناف بتظهر في تبويب المنيو على جوجل')); ?>
        <?php $err('menus'); if (empty($errors['menus'])): ?>
        <?= csrf_field() ?><?= $hidden ?><input type="hidden" name="action" value="menu"><input type="hidden" name="src" value="<?= e(implode(',', $msrc)) ?>"><input type="hidden" name="currency0" value="<?= e($mcur) ?>"><?php $base($menus); $open(); ?>
        <?php if (count($menus) > 1): ?><p class="text-xs text-amber-700 mb-3"><?= e(t('يوجد %s منيو. المعروض هنا الأول فقط، وباقي المنيوهات تبقى كما هي عند الحفظ.', count($menus))) ?></p><?php endif; ?>
        <label class="block mb-4"><span class="label"><?= e(t('اسم المنيو')) ?></span><input name="menu_name" maxlength="140" class="input sm:!w-64" value="<?= e($menuName) ?>"></label>
        <?php if (count(array_unique($mcurs)) > 1): ?><p class="text-xs text-amber-700 mb-3"><?= e(t('الأسعار هنا بأكثر من عملة: %s. كل سعر يبقى بعملته، وتغيير خانة العملة يوحّدها كلها.', implode('، ', array_unique($mcurs)))) ?></p><?php endif; ?>
        <textarea name="menu" aria-label="<?= e(t('منيو الأكل')) ?>" rows="8" class="input font-mono text-sm" data-rows="<?= e(t('القسم')) ?>|<?= e(t('الصنف')) ?>|<?= e(t('السعر')) ?>" placeholder="<?= e(t('القسم | الصنف | السعر')) ?>"><?= e(implode("\n", $mlines)) ?></textarea>
        <div class="flex justify-end items-center gap-3 mt-5 pt-4 border-t border-ink-100">
          <label class="text-sm me-auto flex items-center gap-2"><?= e(t('العملة')) ?> <input name="currency" required pattern="[A-Za-z]{3}" title="<?= e(t('اكتب رمز العملة من ثلاثة حروف، مثل SAR.')) ?>" class="input !mt-0 !w-20 !py-1.5" dir="ltr" maxlength="3" value="<?= e($mcur) ?>"></label>
          <?php if ($canEdit): ?><button class="btn-primary"><?= e(t('حفظ المنيو')) ?></button><?php endif; ?>
        </div></fieldset><?php endif; ?>
      </form>
      <?php endif; ?>
      </div>

      <?php /* ================= العمود الجانبي ================= */ ?>
      <aside class="space-y-4 lg:sticky lg:top-4 order-first lg:order-none">
        <div id="gl-score" class="card p-5"></div>
        <div id="gl-preview" class="card p-5 hidden lg:block"></div>
      </aside>
    </div>

    <div id="gl-dirty" class="fixed bottom-5 inset-x-0 z-50 flex justify-center pointer-events-none" style="display:none">
      <div class="pointer-events-auto flex items-center gap-3 rounded-full bg-ink-900 text-white shadow-2xl ps-5 pe-2 py-2 text-sm">
        <span class="w-2 h-2 shrink-0 rounded-full bg-amber-400 animate-pulse"></span><span id="gl-dirty-t" role="status"></span>
        <button type="button" id="gl-dirty-save" class="rounded-full bg-white text-ink-900 px-3 py-1 font-medium"><?= e(t('حفظ')) ?></button>
        <button type="button" id="gl-dirty-go" class="rounded-full bg-white/15 hover:bg-white/25 px-3 py-1"><?= e(t('روح للتعديل')) ?></button>
      </div>
    </div>

    <script<?= csp_nz() ?>>window.GLX = <?= json_encode(['locs' => $canEdit ? array_map(function ($o) use ($splitLabel) { return array_merge([$o['key']], $splitLabel($o['label'])); }, $otherLocs) : [], 'title' => $d['title'] ?? '', 'cat' => $cats['primaryCategory']['displayName'] ?? '', 'review' => $revUrl, 'edit' => $canEdit, 'tz' => site_timezone(), 'menuCur' => (string)($mcur ?? $currency), 'verified' => $verified ? true : ($verUnknown ? null : false), 'un' => array_values(array_filter([!empty($errors['attrs']) || !empty($errors['meta']) ? 'attributes' : '', !empty($errors['services']) ? 'services' : '', !empty($errors['actions']) ? 'action_add' : '', !empty($errors['menus']) ? 'menu' : ''])), 'st' => (string)($d['openInfo']['status'] ?? ''), 'wknd' => array_map(function ($x) { return ['sat' => 'SATURDAY', 'sun' => 'SUNDAY', 'mon' => 'MONDAY', 'tue' => 'TUESDAY', 'wed' => 'WEDNESDAY', 'thu' => 'THURSDAY', 'fri' => 'FRIDAY'][$x]; }, array_keys(cx_weekend_days())), 'food' => (bool)$isFood, 'cur' => (string)$currency, 's' => [
      'score' => t('اكتمال الملف'), 'scoreHint' => t('الملفات الكاملة بتظهر أكتر في بحث جوجل والخرايط.'), 'left' => t('الخطوات المتبقية: %s'), 'allDone' => t('الملف كامل'),
      'c_phone' => t('رقم تليفون'), 'c_site' => t('موقع إلكتروني'), 'c_desc' => t('وصف 250 حرف على الأقل'), 'c_hours' => t('مواعيد العمل'), 'c_special' => t('مواعيد الأجازات الجاية'), 'c_attrs' => t('3 خصائص على الأقل'), 'c_services' => t('الخدمات'), 'c_actions' => t('رابط حجز أو طلب'), 'c_menu' => t('المنيو'), 'c_verif' => t('التحقق'),
      'undo' => t('تراجع'), 'clashT' => t('تغيّرت هذه البيانات على Google بعد أن فتحت الصفحة'), 'clashBy' => t('آخر من حفظها من المنصة: %s.'), 'clashP' => t('لم نحفظ شيئًا، وما كتبته باقٍ في الصفحة. قارن ثم اختر النسخة التي تبقى.'),
      'leaveT' => t('تعديلات غير محفوظة'), 'leaveB' => t('ستفقد ما لم تحفظه في: %s'), 'leaveOk' => t('المغادرة بلا حفظ'), 'stay' => t('البقاء في الصفحة'), 'nowG' => t('الموجود على Google الآن:'), 'mine' => t('احفظ نسختي بدلًا منه'), 'theirs' => t('اعتمد الموجود على Google'), 'others' => t('احفظ الأقسام الأخرى أولًا، لأن تحميل النسخة الحالية يعيد فتح الصفحة.'), 'confirmAdd' => t('ستُضاف هذه المواعيد إلى الفروع التالية. عددها: %s'), 'wasSet' => t('تغيّرت مواعيد الأسبوع كله.'), 'okState' => t('مكتمل'), 'noState' => t('غير مكتمل'), 'fitr' => t('عيد الفطر (تاريخ تقديري)'), 'adha' => t('عيد الأضحى (تاريخ تقديري)'), 'openNow' => t('مفتوح دلوقتي'), 'closedNow' => t('مقفول دلوقتي'), 'closesAt' => t('بيقفل %s'), 'opensAt' => t('بيفتح %s'), 'closed' => t('مقفول'), 'h24' => t('24 ساعة'), 'overnight' => t('لحد تاني يوم'),
      'p_95' => t('9ص-5م أيام الشغل'), 'p_all' => t('كل يوم 12ظ-12ص'), 'p_247' => t('24/7'), 'p_fri' => t('إجازة أسبوعية: %s', implode(t('، '), cx_weekend_days())), 'opensDay' => t('يفتح %s %s'), 'shutF' => t('مغلق نهائيًا'), 'shutT' => t('مغلق مؤقتًا'), 'unk' => t('تعذّرت قراءته'), 'weekHours' => t('%s ساعة في الأسبوع'),
      'addRow' => t('+ يوم كمان'), 'past' => t('التاريخ ده عدّى'), 'dup' => t('التاريخ متكرر'), 'chars' => t('%s / 750 حرف'), 'descShort' => t('الوصف قصير - جوجل بيفضّل 250 حرف أو أكتر'), 'descPhone' => t('جوجل بيرفض الوصف اللي فيه أرقام تليفون أو روابط'),
      'attrSearch' => t('دوّر في الخصائص...'), 'attrOn' => t('%s من %s مفعّلة'), 'onlyOn' => t('المفعّل بس'),
      'preview' => t('معاينة الظهور على جوجل'), 'previewNote' => t('تقريبية - شكل جوجل الحقيقي ممكن يختلف.'), 'call' => t('اتصال'), 'site' => t('الموقع'), 'dir' => t('الاتجاهات'),
      'noName' => t('اكتب الاسم'), 'badPrice' => t('السعر لازم يكون رقم'), 'addItem' => t('+ ضيف سطر'), 'del' => t('شيل'), 'items' => t('%s عنصر'),
      'dirtyN' => t('تعديلات مش محفوظة في %s'), 'leave' => t('فيه تعديلات مش محفوظة. تخرج؟'), 'copied' => t('اتنسخ'), 'saveN' => t('حفظ على الفروع المحددة (%s)'), 'confirmN' => t('ستُستبدل مواعيد الفروع الأخرى التالية. عددها: %s'), 'confirmEnd' => t('متأكد؟'),
      'allClosed' => t('كل الأيام مغلقة، وسيعرض Google الفرع بلا مواعيد عمل. هل تريد الحفظ؟'), 'allGone' => t('ستُحذف كل الخدمات من Google. هل تريد المتابعة؟'), 'overlap' => t('الفترات متداخلة'), 'fromL' => t('يفتح'), 'toL' => t('يغلق'), 'price' => t('السعر'), 'fail' => t('تعذّر الحفظ. تحقق من الاتصال ثم أعد المحاولة.'), 'saving' => t('جارٍ الحفظ…'), 'copyFail' => t('انسخ الرابط يدويًا:'),
      'hol' => ['OM' => [['11-20', t('اليوم الوطني')]], 'IQ' => [['01-01', t('رأس السنة')], ['01-06', t('عيد الجيش')], ['05-01', t('عيد العمال')]], 'JO' => [['01-01', t('رأس السنة')], ['05-01', t('عيد العمال')], ['05-25', t('عيد الاستقلال')], ['12-25', t('عيد الميلاد')]], 'LB' => [['01-01', t('رأس السنة')], ['05-01', t('عيد العمال')], ['11-22', t('عيد الاستقلال')], ['12-25', t('عيد الميلاد')]], 'MA' => [['01-01', t('رأس السنة')], ['01-11', t('ذكرى وثيقة الاستقلال')], ['05-01', t('عيد العمال')], ['07-30', t('عيد العرش')], ['11-06', t('ذكرى المسيرة الخضراء')], ['11-18', t('عيد الاستقلال')]], 'TN' => [['01-01', t('رأس السنة')], ['03-20', t('عيد الاستقلال')], ['05-01', t('عيد العمال')], ['07-25', t('عيد الجمهورية')]], 'DZ' => [['01-01', t('رأس السنة')], ['05-01', t('عيد العمال')], ['07-05', t('عيد الاستقلال')], ['11-01', t('عيد الثورة')]], 'SA' => [['02-22', t('يوم التأسيس')], ['09-23', t('اليوم الوطني')]], 'AE' => [['01-01', t('رأس السنة')], ['12-02', t('اليوم الوطني')], ['12-03', t('اليوم الوطني (اليوم الثاني)')]], 'KW' => [['01-01', t('رأس السنة')], ['02-25', t('اليوم الوطني')], ['02-26', t('يوم التحرير')]], 'QA' => [['12-18', t('اليوم الوطني')]], 'BH' => [['01-01', t('رأس السنة')], ['05-01', t('عيد العمال')], ['12-16', t('اليوم الوطني')], ['12-17', t('اليوم الوطني (اليوم الثاني)')]], 'JO' => [['01-01', t('رأس السنة')], ['05-01', t('عيد العمال')], ['05-25', t('عيد الاستقلال')]]][ws_country()] ?? (ws_country() !== 'EG' ? [] : [['12-31', t('ليلة رأس السنة')], ['01-01', t('رأس السنة')], ['01-07', t('عيد الميلاد (شرقي)')], ['04-25', t('تحرير سينا')], ['05-01', t('عيد العمال')], ['07-23', t('ثورة يوليو')], ['10-06', t('6 أكتوبر')]]),
    ]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/ui-gmb_location.js?v=<?= asset_v('assets/ui-gmb_location.js') ?>"></script>
    <?php
});
