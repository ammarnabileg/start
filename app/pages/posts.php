<?php
$err = null;
$z = zernio_or_null($err);
$fxd0 = getenv('UI_FIXTURES');
if ($fxd0 && is_file($fxd0 . '/posts_fake_z.php')) $z = require $fxd0 . '/posts_fake_z.php'; // اختبارات بس: الكتابة بتتسجل بدل ما تتبعت

/** ملاحظات الفريق الداخلية (مابتتنشرش) */
function ps_notes_ok(): bool { static $ok = null; if ($ok === null) { try { db()->query('SELECT 1 FROM post_notes LIMIT 1'); $ok = true; } catch (Throwable $e) { $ok = false; } } return $ok; }
function ps_notes(array $ids): array
{
    if (!$ids || !ps_notes_ok()) return [];
    $st = db()->prepare('SELECT n.post_id, n.body, n.created_at, u.name FROM post_notes n LEFT JOIN users u ON u.id = n.user_id WHERE n.workspace_id = ? AND n.post_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY n.id');
    $st->execute(array_merge([(int)ws('id')], $ids));
    $out = []; foreach ($st->fetchAll() as $r) $out[$r['post_id']][] = ['b' => $r['body'], 'at' => $r['created_at'], 'by' => (string)($r['name'] ?? '')];
    return $out;
}
/** نسخة مجدولة من منشور (إعادة نشر) */
function ps_repost(Zernio $z, string $id, DateTime $dt): string
{
    $p = pub_get_post($z, $id);
    $copy = ['content' => (string)($p['content'] ?? ''), 'timezone' => site_timezone(), 'scheduledFor' => ps_utc($dt)];
    if ($m = ps_media($p)) $copy['mediaItems'] = $m;
    $pl = ps_platforms($p); if (!$pl) throw new ZernioException(t('لا حسابات لهذا المنشور.'));
    $copy['platforms'] = $pl;
    return (string)(ps_create($z, $copy)['post']['_id'] ?? '');
}

/** حذف ما يخص منشورًا محذوفًا في قاعدتنا. يرجع عدد منشورات الخطط التي عادت مسودات */
function ps_forget(string $id): int
{
    $n = 0; try { $n = cpl_post_gone($id); } catch (Throwable $e) { error_log('post gone: ' . $e->getMessage()); }
    foreach (['post_tags', 'post_notes', 'post_evergreen'] as $tb) { try { db()->prepare("DELETE FROM $tb WHERE workspace_id = ? AND post_id = ?")->execute([(int)ws('id'), $id]); } catch (Throwable $e) {} }
    return $n;
}
/** كل المنشورات حتى 2000 (للترتيب والبحث وقيد الحسابات): الصفحات تُجلب معًا. يُرجع [القائمة، الإجمالي لدى الخدمة] */
function ps_fetch_all(Zernio $z, string $status, string $by): array
{
    $q = function (int $n) use ($status, $by) { return ['status' => $status ?: null, 'page' => $n, 'limit' => 100, 'sortBy' => $by, 'profileId' => zernio_profile()]; };
    $r = $z->posts($q(1)); $out = (array)($r['posts'] ?? []); $pages = (int)($r['pagination']['pages'] ?? 1); $total = (int)($r['pagination']['total'] ?? count($out)); $last = min(20, $pages);
    if ($last > 2) { try { $z->prefetch(array_map(function ($n) use ($q) { return ['/v1/posts', $q($n)]; }, range(2, $last))); } catch (Throwable $e) {} }
    for ($n = 2; $n <= $last; $n++) $out = array_merge($out, (array)($z->posts($q($n))['posts'] ?? []));
    return [$out, max($total, count($out))];
}

/** عنصر التقويم */
function ps_cal_item(array $p): ?array
{
    $w = $p['scheduledFor'] ?? $p['publishedAt'] ?? $p['createdAt'] ?? null; if (!$w) return null;
    static $tgM = null, $egM = null; // مرة لكل طلب، لا لكل منشور
    if ($tgM === null) { $tgM = function_exists('an_tags_available') && an_tags_available() ? an_tags_map() : []; $egM = []; try { $s = db()->prepare('SELECT post_id, every_days FROM post_evergreen WHERE workspace_id = ?'); $s->execute([(int)ws('id')]); foreach ($s->fetchAll() as $r) $egM[$r['post_id']] = (int)$r['every_days']; } catch (Throwable $e) {} }
    return ['id' => $p['_id'], 'at' => (string)$w, 'st' => (string)($p['status'] ?? ''), 'mv' => in_array((string)($p['status'] ?? ''), ['scheduled', 'draft'], true) && !empty($p['scheduledFor']) && !isset(ps_pending()[(string)($p['_id'] ?? '')]) && ps_allowed($p, true),
        'txt' => mb_substr((string)($p['content'] ?? ''), 0, 120), 'sx' => mb_substr((string)($p['content'] ?? ''), 120, 2000), 'pend' => isset(ps_pending()[(string)($p['_id'] ?? '')]) ? 1 : 0, 'pf' => array_values(array_unique(array_map(function ($pl) { return (string)($pl['platform'] ?? ''); }, $p['platforms'] ?? []))),
        'ac' => array_values(array_unique(array_filter(array_map(function ($pl) { return (string)pub_acc_id($pl['accountId'] ?? ''); }, $p['platforms'] ?? [])))),
        'tg' => $tgM[(string)($p['_id'] ?? '')] ?? [],
        'eg' => $egM[(string)($p['_id'] ?? '')] ?? 0,
        'img' => (($p['mediaItems'][0]['type'] ?? '') === 'image') ? thumb_url((string)($p['mediaItems'][0]['url'] ?? ''), 320) : ''];
}
/** كل المنشورات المجدولة في فترة (مش أول 100 بس): صفحات مترتبة بالميعاد لحد ما نعدّي آخر الفترة */
function ps_cal_scheduled(Zernio $z, int $from, int $to, ?array $fixture = null): array
{
    $in = function ($p) use ($from, $to) { $t = strtotime((string)($p['scheduledFor'] ?? '')); return $t && $t >= $from && $t <= $to; };
    if ($fixture !== null) return array_values(array_filter($fixture, function ($p) use ($in) { return ($p['status'] ?? '') === 'scheduled' && $in($p); }));
    $out = [];
    for ($pg = 1; $pg <= 40; $pg++) {
        $r = $z->posts(['status' => 'scheduled', 'limit' => 100, 'page' => $pg, 'sortBy' => 'scheduled-asc', 'profileId' => zernio_profile()]);
        $list = (array)($r['posts'] ?? []);
        foreach ($list as $p) if ($in($p)) $out[] = $p;
        // مع أكتر من اتصال الصفحة بتبقى مدموجة من كذا اتصال، فعدد الصفحات/آخر عنصر بتاع اتصال واحد بس:
        // نكمّل لحد ما الصفحة تفضى أو كل اللي فيها بعد نهاية الفترة
        if (!$list) break;
        $minT = PHP_INT_MAX; foreach ($list as $p) { $t = strtotime((string)($p['scheduledFor'] ?? '')); if ($t && $t < $minT) $minT = $t; }
        // اتصال واحد: عدد الصفحات من الرد، وإن غاب فالصفحة الناقصة هي الأخيرة
        $np = (int)($r['pagination']['pages'] ?? 0); $one = !(method_exists($z, 'isMulti') && $z->isMulti());
        if ($minT > $to || ($one && ($np ? $pg >= $np : count($list) < 100))) break;
    }
    return $out;
}
/** غير المجدول (منشور، فاشل، مسودة) داخل فترة: صفحات بالأحدث حتى نتجاوز بداية الفترة */
/** المسودات ذات الموعد القادم: قد تكون كُتبت قبل شهور، فلا نتوقف عند تاريخ كتابتها */
function ps_cal_drafts(Zernio $z, int $from, int $to): array
{
    $out = [];
    for ($pg = 1; $pg <= 6; $pg++) {
        $list = (array)($z->posts(['status' => 'draft', 'limit' => 100, 'page' => $pg, 'sortBy' => 'created-desc', 'profileId' => zernio_profile()])['posts'] ?? []);
        foreach ($list as $p) { $t = strtotime((string)($p['scheduledFor'] ?? '')); if (($p['status'] ?? '') === 'draft' && $t && $t >= $from && $t <= $to) $out[] = $p; }
        if (count($list) < 100) return [$out, false];
    }
    return [$out, true];
}
function ps_cal_other(Zernio $z, int $from, int $to, string $status = '', bool $keepFirst = false, int $max = 6): array
{
    $out = []; $partial = false; $oldest = 0;
    for ($pg = 1; $pg <= $max; $pg++) {
        $list = (array)($z->posts(['status' => $status ?: null, 'limit' => 100, 'page' => $pg, 'sortBy' => 'created-desc', 'profileId' => zernio_profile()])['posts'] ?? []);
        if (!$list) break;
        $maxT = 0;
        foreach ($list as $p) {
            $c = strtotime((string)($p['createdAt'] ?? '')); if ($c > $maxT) $maxT = $c; if ($c && (!$oldest || $c < $oldest)) $oldest = $c;
            if (($p['status'] ?? '') === 'scheduled') continue;
            $t = strtotime((string)($p['scheduledFor'] ?? $p['publishedAt'] ?? $p['createdAt'] ?? ''));
            if (($t && $t >= $from && $t <= $to) || ($keepFirst && $pg === 1)) $out[] = $p; // الأولى كاملة: منها مسودات «جدولة الأيام الخالية»
        }
        if (count($list) < 100 || ($maxT && $maxT < $from - 45 * 86400)) break; // آخر صفحة، أو تجاوزنا بداية الفترة
        if ($pg === $max) $partial = true;
    }
    return [$out, $partial ? $oldest : false]; // ناقصة: تاريخ إنشاء أقدم ما وصل
}
/** أعداد التبويبات المحفوظة لهذه الجلسة، أو مصفوفة فارغة */
function ps_counts_key(): string { return 'ps_counts_' . (int)ws('id') . (acc_allowed() !== null ? '_r' : ''); }
function ps_counts_kept(Zernio $z): array
{
    $c = $_SESSION[ps_counts_key()] ?? null; $v = method_exists($z, 'postsVersion') ? $z->postsVersion() : '';
    return $c && ($c['v'] ?? '') === $v && $c['t'] > time() - 180 && !isset($_GET['refresh']) ? (array)$c['d'] : [];
}
if ($z && ($_GET['ajax'] ?? '') === 'counts') {
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    $sts = ['scheduled', 'failed', 'draft', 'published', 'partial', 'cancelled']; $counts = ps_counts_kept($z);
    if (!$counts) {
        $v = method_exists($z, 'postsVersion') ? $z->postsVersion() : ''; $ck = ps_counts_key(); $held = sess_pause();
        try {
            $all = null; $lim = acc_allowed() !== null;
            if ($lim || ($z instanceof ZernioMulti && $z->several())) { [$all, $n0] = ps_fetch_all($z, '', 'created-desc'); if (!$lim && $n0 > 2000) $all = null; } // المقيَّد بحسابات يُعد ما يراه، والمنشور المقسّم يُعد مرة
            if ($all !== null) {
                $counts = array_fill_keys($sts, 0);
                foreach (array_filter($all, 'ps_allowed') as $p) { $k = (string)($p['status'] ?? ''); if (isset($counts[$k])) $counts[$k]++; }
            } else {
                $cq = function (string $k) { return ['status' => $k, 'limit' => 1, 'page' => 1, 'profileId' => zernio_profile()]; };
                try { $z->prefetch(array_map(function ($k) use ($cq) { return ['/v1/posts', $cq($k)]; }, $sts)); } catch (Throwable $e) {}
                foreach ($sts as $k) { $r = $z->posts($cq($k)); $counts[$k] = (int)($r['pagination']['total'] ?? count($r['posts'] ?? [])); }
            }
        } catch (Throwable $e) { error_log('posts counts: ' . $e->getMessage()); sess_resume($held); exit(json_encode(['ok' => false])); }
        sess_resume($held); if (empty($z->partial)) $_SESSION[$ck] = ['t' => time(), 'v' => $v, 'd' => $counts];
    }
    exit(json_encode(['ok' => true, 'counts' => $counts]));
}
if ($z && ($_GET['ajax'] ?? '') === 'cal') {
    header('Content-Type: application/json; charset=utf-8');
    $tz = new DateTimeZone(site_timezone());
    $f = DateTime::createFromFormat('!Y-m-d', (string)($_GET['from'] ?? ''), $tz); $t = DateTime::createFromFormat('!Y-m-d', (string)($_GET['to'] ?? ''), $tz);
    if (!$f || !$t || $t < $f) exit(json_encode(['ok' => false]));
    if ($t->getTimestamp() - $f->getTimestamp() > 120 * 86400) $t = (clone $f)->modify('+120 day');
    $t->setTime(23, 59, 59);
    $fxp = getenv('POSTS_FIXTURE') ?: (getenv('UI_FIXTURES') ? getenv('UI_FIXTURES') . '/posts.json' : '');
    $fx = ($fxp && is_file($fxp)) ? (array)(json_decode((string)file_get_contents($fxp), true)['posts'] ?? []) : null;
    try {
        $cst = (string)($_GET['status'] ?? ''); if (!in_array($cst, ['scheduled', 'published', 'draft', 'failed', 'partial'], true)) $cst = ''; // التبويب المفتوح يبقى ساريًا عند التنقل
        $rows = $cst === '' || $cst === 'scheduled' ? ps_cal_scheduled($z, $f->getTimestamp(), $t->getTimestamp(), $fx) : []; $partial = false;
        if ($fx === null && $cst !== 'scheduled' && $f->getTimestamp() < time()) { [$oth, $partial] = ps_cal_other($z, $f->getTimestamp(), $t->getTimestamp(), $cst, false, isset($_GET['deep']) ? 30 : 6); $old = $partial; $partial = (bool)$partial; $rows = array_merge($rows, $oth); }
        if ($fx === null && in_array($cst, ['', 'draft'], true) && $t->getTimestamp() > time()) { [$oth, $p2] = ps_cal_drafts($z, max(time(), $f->getTimestamp()), $t->getTimestamp()); $partial = $partial || $p2; $has = array_flip(array_map(function ($p) { return (string)($p['_id'] ?? ''); }, $rows)); foreach ($oth as $p) { $pi = (string)($p['_id'] ?? ''); if (!isset($has[$pi])) { $has[$pi] = 1; $rows[] = $p; } } }
        $items = array_values(array_filter(array_map('ps_cal_item', array_filter($rows, 'ps_allowed'))));
        exit(json_encode(['ok' => true, 'partial' => $partial, 'old' => !empty($old) ? (new DateTime('@' . $old))->setTimezone($tz)->format('Y-m-d') : '', 'deep' => isset($_GET['deep']), 'items' => $items, 'from' => $f->format('Y-m-d'), 'to' => $t->format('Y-m-d')], JSON_UNESCAPED_UNICODE));
    } catch (Throwable $ex) { exit(json_encode(['ok' => false, 'error' => ps_err($ex)], JSON_UNESCAPED_UNICODE)); }
}

if ($z && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'vary') {
    header('Content-Type: application/json; charset=utf-8');
    if (($_POST['mode'] ?? '') !== 'fast' && !can('ai.use')) exit(json_encode(['ok' => false, 'error' => t('مالكش صلاحية استخدام الذكاء الاصطناعي.')], JSON_UNESCAPED_UNICODE));
    $ids = array_slice(array_values(array_filter(array_map('strval', (array)($_POST['ids'] ?? [])), function ($x) { return preg_match('/^[\w-]{1,64}$/', $x); })), 0, 12);
    if (count($ids) < 2) exit(json_encode(['ok' => false, 'error' => t('محتاج منشورين على الأقل.')], JSON_UNESCAPED_UNICODE));
    try {
        $base = (string)(ps_own($z, $ids[0])['content'] ?? '');
        if (trim($base) === '') throw new ZernioException(t('النص مينفعش يكون فاضي.'));
        $n = count($ids);
        if (($_POST['mode'] ?? '') === 'fast') {
            // صياغات بالقواعد (من غير AI ولا كريديت): نفس المعلومات بترتيب وافتتاحية وختام مختلفين
            $out = []; foreach ($ids as $i => $id) $out[] = ['id' => $id, 'text' => ps_vary_text($base, $i)];
            echo json_encode(['ok' => true, 'items' => $out, 'base' => $base, 'fast' => true], JSON_UNESCAPED_UNICODE); exit;
        }
        $sys = 'POST_VARIANTS_JSON. أنت كاتب محتوى سوشيال ميديا. سيُنشر المحتوى نفسه ' . $n . ' مرات في أيام مختلفة، والمنصات تقلل وصول النص المتكرر. اكتب ' . $n . ' صياغات مختلفة بالمعنى والمعلومات نفسها تمامًا (نفس الأسعار والأرقام والروابط والهاشتاجات المهمة)، '
            . 'كل واحدة بافتتاحية وترتيب مختلف، وبنفس اللغة واللهجة والطول تقريبًا. لا تضف معلومات جديدة. أعد JSON فقط بالشكل {"variants":["...","..."]}.';
        $r = ai_chat([['role' => 'system', 'content' => $sys . ai_country_note()], ['role' => 'user', 'content' => $base]], min(3800, 300 + $n * 220), 'compose');
        // بنقبل أي شكل: {"variants":[..]} أو [..] أو مفتاح تاني، ولو الرد اتقطع بناخد اللي كامل منه
        $txt = trim((string)$r['text']); $txt = preg_replace('/^```(?:json)?|```$/m', '', $txt);
        $j = json_decode($txt, true);
        if (!is_array($j) && preg_match('/[\[{].*[\]}]/s', $txt, $m)) $j = json_decode($m[0], true);
        $list = is_array($j) ? ($j['variants'] ?? $j['items'] ?? $j['texts'] ?? (array_keys($j) === range(0, count($j) - 1) ? $j : (array)reset($j))) : [];
        if (!$list && preg_match_all('/"((?:[^"\\\\]|\\\\.){20,})"/u', $txt, $mm)) $list = array_map(function ($x) { return json_decode('"' . $x . '"') ?? $x; }, $mm[1]);
        $v = array_values(array_filter(array_map(function ($x) { return trim(is_array($x) ? (string)($x['text'] ?? reset($x)) : (string)$x); }, (array)$list), 'strlen'));
        // اللي ناقص بيتكمّل بالقواعد بدل ما نرفض الكل
        for ($k = count($v); $k < $n; $k++) $v[$k] = ps_vary_text($base, $k);
        log_activity('ai.post_variants', $n . ' posts');
        $out = []; foreach ($ids as $i => $id) $out[] = ['id' => $id, 'text' => mb_substr($v[$i], 0, 5000)];
        echo json_encode(['ok' => true, 'items' => $out, 'base' => $base], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $ex) {
        echo json_encode(['ok' => false, 'error' => ps_err($ex)], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// تفضيلات التقويم تُحفظ في حساب المستخدم (طريقة العرض وحد الازدحام)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'calpref') {
    header('Content-Type: application/json; charset=utf-8');
    $cp = ['v' => ($_POST['v'] ?? '') === 'week' ? 'week' : 'month', 'busy' => max(1, min(50, (int)($_POST['busy'] ?? 6)))];
    save_setting('ps_calpref_' . (int)ws('id') . '_' . (int)(current_user()['id'] ?? 0), json_encode($cp));
    exit(json_encode(['ok' => true] + $cp));
}
// #19 Evergreen: منشور ناجح بيتعاد كل X يوم بصياغة مختلفة (بالقواعد، من غير AI) - #20 أوقات ممنوعة للنشر
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['evergreen', 'blackout', 'goals'], true)) {
    header('Content-Type: application/json; charset=utf-8');
    if (!can('posts.manage')) exit(json_encode(['ok' => false, 'error' => t('مالكش صلاحية تفتح الصفحة دي. اطلبها من صاحب الشركة.')], JSON_UNESCAPED_UNICODE));
    $wid = (int)ws('id');
    if ($_POST['action'] === 'goals') {
        if (!can('posts.manage')) { http_response_code(403); exit(json_encode(['error' => t('مالكش صلاحية.')], JSON_UNESCAPED_UNICODE)); }
        try { $mine = $z ? array_flip(array_map(function ($a) { return (string)($a['_id'] ?? ''); }, acc_filter($z->accounts(zernio_profile())))) : []; } catch (Throwable $ex) { $mine = []; }
        if (!$mine) exit(json_encode(['ok' => false, 'error' => t('تعذّر قراءة حسابات الشركة الآن، فلم تُحفظ الأهداف. حاول مرة أخرى.')], JSON_UNESCAPED_UNICODE));
        $g = []; $had = (array)json_decode((string)setting('post_goals_' . $wid, '{}'), true);
        foreach ((array)json_decode((string)($_POST['goals'] ?? '{}'), true) as $k => $n) { if ((int)$n < 1 || (!isset($mine[$k]) && isset($had[$k]))) continue; if (!isset($mine[$k])) exit(json_encode(['ok' => false, 'error' => t('أحد الحسابات غير موجود في هذه الشركة أو غير متاح لك، فلم تُحفظ الأهداف. حدّث الصفحة.')], JSON_UNESCAPED_UNICODE)); $g[(string)$k] = min(100, (int)$n); }
        $all = acc_allowed() === null; // العضو المقيَّد لا يغيّر أهداف حسابات لا يراها
        $g = setting_json_edit('post_goals_' . $wid, function (array $v) use ($g, $mine, $all) { return $g + ($all ? [] : array_diff_key($v, $mine)); }); log_activity('post.goals', (string)count($g));
        exit(json_encode(['ok' => true, 'goals' => $g ?: new stdClass()]));
    }
    if ($_POST['action'] === 'blackout') {
        $rules = []; $hm = '/^([01]\d|2[0-3]):[0-5]\d$/D';
        foreach ((array)json_decode((string)($_POST['rules'] ?? '[]'), true) as $r) {
            $d = array_values(array_intersect(array_map('intval', (array)($r['days'] ?? [])), range(0, 6)));
            $f = preg_match($hm, (string)($r['from'] ?? '')) ? $r['from'] : ''; $t2 = preg_match($hm, (string)($r['to'] ?? '')) ? $r['to'] : '';
            if ($d && $f !== '' && $t2 !== '' && $f !== $t2) $rules[] = ['days' => $d, 'from' => $f, 'to' => $t2];
        }
        $bq = []; if ($rules && ($zq = zernio_or_null())) { save_setting('ps_blackout_' . $wid, json_encode(array_slice($rules, 0, 10))); try { foreach (pub_queue_choices(pub_queues($zq, (string)current_profile_id($zq))) as $q1) if ($q1['blk']) $bq[] = t('«%s» (%s)', $q1['n'], $q1['blk']); } catch (Throwable $e) { error_log('blackout queues: ' . $e->getMessage()); } } // الطابور لا يتخطى الأوقات الممنوعة: ننبّه
        $inN = count((array)json_decode((string)($_POST['rules'] ?? '[]'), true)); $rules = array_slice($rules, 0, 10);
        save_setting('ps_blackout_' . $wid, json_encode($rules)); log_activity('settings.update', 'post blackout rules: ' . count($rules));
        exit(json_encode(['ok' => true, 'rules' => $rules, 'note' => trim(($bq ? t('في هذه الطوابير مواعيد تقع في الأوقات الممنوعة، وستُنشر فيها ما لم تغيّرها: %s.', implode('، ', $bq)) . ' ' : '') . ($inN > count($rules) ? t('حُفظت %s قاعدة من %s. لا تُحفظ قاعدة بلا يوم، أو بوقت غير صحيح، أو تتساوى بدايتها ونهايتها، ولا ما زاد على 10.', count($rules), $inN) : ''))], JSON_UNESCAPED_UNICODE));
    }
    $id = preg_replace('/[^\w-]/', '', (string)($_POST['id'] ?? '')); $every = max(0, min(365, (int)($_POST['every'] ?? 0)));
    if ($id === '') exit(json_encode(['ok' => false], JSON_UNESCAPED_UNICODE));
    if ($every && $every < 7) exit(json_encode(['ok' => false, 'error' => t('أقل مدة بين مرتين 7 أيام. اكتب 7 أو أكثر.')], JSON_UNESCAPED_UNICODE));
    if ($z) { try { $egp = ps_own($z, $id); if ($every && ($egp['status'] ?? '') !== 'published') throw new ZernioException(t('إعادة النشر التلقائية للمنشورات المنشورة فقط.')); } catch (Throwable $e) { if ($every || !($e instanceof ZernioException) || (int)$e->status !== 404) exit(json_encode(['ok' => false, 'error' => ps_err($e)], JSON_UNESCAPED_UNICODE)); } }
    if (!$every) db()->prepare('DELETE FROM post_evergreen WHERE workspace_id = ? AND post_id = ?')->execute([$wid, $id]);
    else db()->prepare('INSERT INTO post_evergreen (workspace_id, post_id, every_days, next_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE every_days = VALUES(every_days), next_at = VALUES(next_at), last_error = NULL')
        ->execute([$wid, $id, $every, date('Y-m-d H:i:s', time() + $every * 86400)]);
    log_activity('post.evergreen', $id . ' ' . $every);
    exit(json_encode(['ok' => true, 'every' => $every], JSON_UNESCAPED_UNICODE));
}

// #15 أفكار الأسبوع (AI، بيصرف كريديت بس لما تدوس): 7 أفكار من بيانات الشركة في قاعدة المعرفة + المواسم الجاية
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'week_ideas') {
    header('Content-Type: application/json; charset=utf-8');
    if (!can('ai.use') || !can('posts.create') || !ai_connection()) exit(json_encode(['ok' => false, 'error' => t('مالكش صلاحية استخدام الذكاء الاصطناعي.')], JSON_UNESCAPED_UNICODE));
    try {
        $kb = function_exists('kb_compile') ? mb_substr(kb_split_docs(kb_compile((int)ws('id'), 'خدمات منتجات عروض جمهور'))[0], 0, 3500) : ''; // الملفات المرفوعة تُضاف داخل حدودها في ai_with_kb بكلمات الطلب نفسها
        $se = function_exists('ps_seasons') ? implode('، ', array_map(function ($x) { return $x['n'] . ' ' . $x['d']; }, ps_seasons(date('Y-m-d'), date('Y-m-d', strtotime('+14 days'))))) : '';
        $sys = 'WEEK_IDEAS_JSON. أنت مخطط محتوى سوشيال ميديا. اكتب 7 أفكار منشورات لأسبوع واحد (فكرة لكل يوم) لنفس الشركة، متنوعة: تعليمي، شرح خدمة، سؤال للتفاعل، خلف الكواليس، نصيحة، خطأ شائع، دعوة للتواصل. اذكر عرضًا فقط إن كان موجودًا في معلومات الشركة. لا تخترع قصة عميل ولا شهادة ولا خصمًا ولا سعرًا ولا رقمًا غير مذكور في معلومات الشركة أو في الطلب. '
            . 'لكل فكرة: عنوان قصير ومسودة منشور 2-4 سطور بنفس لغة ولهجة الشركة. أعد JSON فقط: {"ideas":[{"t":"...","b":"..."}]}' . ai_country_note();
        $r = ai_chat([['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => "معلومات الشركة:\n" . ($kb ?: '(لا يوجد)') . "\nنبحث عن: خدمات منتجات عروض جمهور" . ($se ? "\nمناسبات قريبة: " . $se : '')]], 1800, 'compose');
        $txt = (string)$r['text']; if (preg_match('/\{.*\}/s', $txt, $m)) $txt = $m[0];
        $ideas = array_values(array_filter(array_map(function ($x) { return is_array($x) ? ['t' => mb_substr(trim((string)($x['t'] ?? '')), 0, 120), 'b' => mb_substr(trim((string)($x['b'] ?? '')), 0, 1500)] : null; }, (array)(json_decode($txt, true)['ideas'] ?? [])), function ($x) { return $x && $x['b'] !== ''; }));
        if (!$ideas) throw new ZernioException(t('لم يكن الرد بالشكل المتوقع، حاول مرة أخرى.'));
        log_activity('ai.week_ideas', count($ideas) . '');
        echo json_encode(['ok' => true, 'ideas' => array_slice($ideas, 0, 7), 'kb' => $kb !== ''], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $ex) { echo json_encode(['ok' => false, 'error' => ps_err($ex)], JSON_UNESCAPED_UNICODE); }
    exit;
}

// إجراءات سريعة من الصفحة (JSON): ميعاد جديد، إعادة محاولة، نسخة، تأجيل جماعي
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $z && ($_POST['action'] ?? '') === 'quick') {
    header('Content-Type: application/json; charset=utf-8');
    $op = (string)($_POST['op'] ?? '');
    if ($op === 'note') {
        if (!can('posts.create')) { http_response_code(403); exit(json_encode(['error' => t('مالكش صلاحية تفتح الصفحة دي. اطلبها من صاحب الشركة.')], JSON_UNESCAPED_UNICODE)); }
        if (!ps_notes_ok()) exit(json_encode(['error' => t('هذه الميزة غير مفعّلة بعد. تواصل مع الدعم لتفعيلها.')], JSON_UNESCAPED_UNICODE));
        $pid = (string)($_POST['ids'][0] ?? ''); $body = trim(mb_substr((string)($_POST['body'] ?? ''), 0, 1000));
        if (!preg_match('/^[\w-]{1,64}$/', $pid) || $body === '') exit(json_encode(['error' => t('اكتب الملاحظة الأول.')], JSON_UNESCAPED_UNICODE));
        try { $np = ps_own($z, $pid, false); } catch (Throwable $e) { exit(json_encode(['error' => ps_err($e)], JSON_UNESCAPED_UNICODE)); }
        db()->prepare('INSERT INTO post_notes (workspace_id, post_id, user_id, body) VALUES (?, ?, ?, ?)')->execute([(int)ws('id'), $pid, (int)(current_user()['id'] ?? 0) ?: null, $body]);
        log_activity('post.note', $pid); $nm = 0; try { $nm = pn_mentions($body, $pid, $np); } catch (Throwable $e) { error_log('post note mention: ' . $e->getMessage()); }
        exit(json_encode(['ok' => [$pid], 'failed' => [], 'nm' => $nm, 'notes' => ps_notes([$pid])[$pid] ?? []], JSON_UNESCAPED_UNICODE));
    }
    if ($op === 'vers') { // نسخ النص السابقة
        $pid = (string)($_POST['ids'][0] ?? ''); try { if (!preg_match('/^[\w-]{1,64}$/', $pid)) throw new ZernioException(t('المنشور غير موجود في هذه الشركة.')); ps_own($z, $pid, false); exit(json_encode(['ok' => [$pid], 'failed' => new stdClass(), 'vers' => pver_list($pid)], JSON_UNESCAPED_UNICODE)); } catch (Throwable $e) { exit(json_encode(['error' => ps_err($e)], JSON_UNESCAPED_UNICODE)); }
    }
    if (in_array($op, ['plinks', 'plink', 'plink_up', 'plink_del'], true)) { // رابط معاينة للعميل
        $pid = (string)($_POST['ids'][0] ?? ''); if (!can('posts.create')) { http_response_code(403); exit(json_encode(['error' => t('مالكش صلاحية تفتح الصفحة دي. اطلبها من صاحب الشركة.')], JSON_UNESCAPED_UNICODE)); }
        try { if (!preg_match('/^[\w-]{1,64}$/', $pid)) throw new RuntimeException(t('المنشور غير موجود في هذه الشركة.')); Zernio::$noCache = true; $p = ps_own($z, $pid, true, true); $u = ''; // من يملك تعديل المنشور
            $ac = []; foreach ($z->accounts(zernio_profile()) as $x) $ac[(string)$x['_id']] = [(string)($x['displayName'] ?? $x['username'] ?? ''), (string)($x['profilePicture'] ?? '')]; $sn = ppv_snap($p, $ac);
            if ($op === 'plink') { $u = ppv_create($sn, $pid, (int)($_POST['days'] ?? 7), (int)(current_user()['id'] ?? 0)); log_activity('post.preview_link', $pid); }
            if ($op === 'plink_up') { if (!ppv_refresh($pid, (int)($_POST['lid'] ?? 0), $sn)) throw new RuntimeException(t('هذا الرابط غير موجود أو لا تملك تعديله.')); log_activity('post.preview_link', $pid); }
            if ($op === 'plink_del') { if (!ppv_revoke($pid, (int)($_POST['lid'] ?? 0))) throw new RuntimeException(t('هذا الرابط غير موجود أو لا تملك إلغاءه.')); log_activity('post.preview_revoke', $pid); }
            exit(json_encode(['ok' => [$pid], 'failed' => new stdClass(), 'url' => $u, 'ext' => array_filter($sn['m'], fn($m) => $m['t'] !== 'image' && !media_by_public((int)ws('id'), $m['u'])) ? 1 : 0, 'links' => ppv_list($pid, $sn)], JSON_UNESCAPED_UNICODE)); } catch (Throwable $e) { exit(json_encode(['error' => $e instanceof PDOException ? t('حدث خطأ. حاول مرة أخرى.') : ps_err($e)], JSON_UNESCAPED_UNICODE)); }
    }
    if ($op === 'tags' || $op === 'tag_add') {
        if (!function_exists('an_tags_available') || !an_tags_available()) exit(json_encode(['error' => t('هذه الميزة غير مفعّلة بعد. تواصل مع الدعم لتفعيلها.')], JSON_UNESCAPED_UNICODE));
        if (!can('posts.create')) { http_response_code(403); exit(json_encode(['error' => t('مالكش صلاحية تفتح الصفحة دي. اطلبها من صاحب الشركة.')], JSON_UNESCAPED_UNICODE)); }
        $ids = array_slice(array_values(array_filter(array_map('strval', (array)($_POST['ids'] ?? [])), function ($x) { return preg_match('/^[\w-]{1,64}$/', $x); })), 0, 100);
        $map = an_tags_map(); $done = []; $bad = [];
        $new = array_filter(array_map('trim', preg_split('/[,،]+/u', (string)($_POST['tags'] ?? ''))), 'strlen');
        foreach ($ids as $id) {
            try { ps_own($z, $id, false); an_set_tags($id, $op === 'tags' ? $new : array_merge($map[$id] ?? [], $new)); $done[] = $id; } catch (Throwable $e) { $bad[$id] = ps_err($e); }
        }
        $map = an_tags_map(); $out = []; foreach ($done as $id) $out[$id] = array_values($map[$id] ?? []);
        if ($done) log_activity('post.tags', count($done) . ' ' . implode(',', $new));
        exit(json_encode(['ok' => $done, 'tags' => $out ?: new stdClass(), 'failed' => $bad ?: new stdClass()], JSON_UNESCAPED_UNICODE));
    }
    $need = in_array($op, ['dup', 'repost', 'note', 'copyshift'], true) ? 'posts.create' : 'posts.manage';
    if (in_array($op, ['repost', 'copyshift'], true) && setting('post_approval_' . (int)ws('id'), '0') === '1') $need = 'posts.manage'; // مايتخطاش موافقة المدير
    if (!can($need)) { http_response_code(403); exit(json_encode(['error' => t('مالكش صلاحية تفتح الصفحة دي. اطلبها من صاحب الشركة.')], JSON_UNESCAPED_UNICODE)); }
    $ids = array_slice(array_values(array_filter(array_map('strval', (array)($_POST['ids'] ?? [])), function ($x) { return preg_match('/^[\w-]{1,64}$/', $x); })), 0, 50);
    if (!in_array($op, ['resched', 'shift', 'replace', 'text', 'repost', 'retry', 'dup', 'copyshift', 'from_draft'], true)) { http_response_code(422); exit(json_encode(['error' => t('هذه العملية غير معروفة. حدّث الصفحة ثم حاول مرة أخرى.')], JSON_UNESCAPED_UNICODE)); }
    if (!$ids) { http_response_code(422); exit(json_encode(['error' => t('حدّد منشورًا واحدًا على الأقل.')], JSON_UNESCAPED_UNICODE)); }
    $tz = new DateTimeZone(site_timezone());
    if (in_array($op, ['replace', 'text', 'shift'], true)) Zernio::$noCache = true; // يُبنى الحفظ على المنشور كما هو الآن
    $ok = []; $fail = []; $kept = []; $warn = []; // warn: موعد داخل وقت ممنوع، نُفّذ مع تنبيه
    @set_time_limit(60 + 20 * count($ids)); @ignore_user_abort(true);
    // نُفّذت العملية نفسها على المنشور قبل قليل (ضغطة ثانية أو طلب مكرر)
    $again = function (string $a, string $d, int $sec) { if (ps_recent($a, $d, $sec)) throw new ZernioException(t('نُفّذت هذه العملية قبل قليل، فلم نكررها. حدّث الصفحة لترى النتيجة.')); };
    foreach ($ids as $id) {
        $lk = false; $dt = null;
        try {
            if (!($lk = ps_lock('post:' . $id))) throw new ZernioException(t('هذا المنشور قيد عملية أخرى الآن. انتظر لحظات ثم حدّث الصفحة.'));
            $p = ps_own($z, $id, true, $op === 'dup'); // الشركة، والحسابات المسموحة، ومسودات الموافقات
            if ($op === 'resched') {
                $dt = DateTime::createFromFormat('Y-m-d\TH:i', (string)($_POST['when'] ?? ''), $tz);
                if (!$dt || $dt < new DateTime('now', $tz)) throw new ZernioException(t('وقت النشر لازم يكون في المستقبل.'));
                ps_reschedule($z, $id, $dt); ps_log_edit('post.reschedule', $id, $p, (string)($p['content'] ?? ''), ps_utc($dt));
            } elseif ($op === 'shift') {
                $n = max(-365, min(365, (int)($_POST['n'] ?? 1))); $u = ($_POST['unit'] ?? 'd') === 'h' ? 'hour' : 'day';
                if (empty($p['scheduledFor'])) throw new ZernioException(t('هذا المنشور غير مجدول.'));
                $was = is_array($_POST['was'] ?? null) && is_string($_POST['was'][$id] ?? null) ? (string)$_POST['was'][$id] : ''; // الموعد الذي يراه المستخدم: التأجيل نسبي، فلا يُطبَّق على موعد تغيّر
                if (!ps_same_time($was, new DateTime((string)$p['scheduledFor']))) throw new ZernioException(t('تغيّر موعد هذا المنشور بعد أن فتحت الصفحة. حدّث الصفحة ثم أعد التأجيل إن لزم.'));
                $dt = new DateTime((string)$p['scheduledFor']); $dt->setTimezone($tz); $dt->modify(($n >= 0 ? '+' : '') . $n . ' ' . $u);
                if ($dt < new DateTime('now', $tz)) throw new ZernioException(t('الموعد الجديد سيكون قد مضى.'));
                ps_reschedule($z, $id, $dt); ps_log_edit('post.shift', $id, $p, (string)($p['content'] ?? ''), ps_utc($dt));
            } elseif ($op === 'replace') {
                $find = (string)($_POST['find'] ?? ''); $repl = (string)($_POST['repl'] ?? '');
                if (trim($find) === '') throw new ZernioException(t('اكتب الكلمة التي تبحث عنها.'));
                if (in_array((string)($p['status'] ?? ''), ['published', 'publishing'], true)) throw new ZernioException(t('نُشر المنشور بالفعل. عدّله من صفحة التعديل على كل منصة.'));
                $old = (string)($p['content'] ?? ''); $n = 0;
                $rx = '/' . preg_quote($find, '/') . '/u' . (empty($_POST['cs']) ? 'i' : ''); // حالة الأحرف تُراعى إن طُلب ذلك فقط
                $sub = function (string $t, &$c) use ($rx, $repl) { $c = 0; $o = preg_replace_callback($rx, function () use ($repl) { return $repl; }, $t, -1, $c); return $o === null ? $t : $o; };
                $new = $sub($old, $n);
                $pls = ps_platforms($p);
                foreach ($pls as &$pl) { if (!empty($pl['customContent'])) { $c = 0; $pl['customContent'] = $sub((string)$pl['customContent'], $c); $n += $c; }
                    foreach (['firstComment', 'title'] as $fk) if (is_string($pl['platformSpecificData'][$fk] ?? null)) { $c = 0; $fv = $sub($pl['platformSpecificData'][$fk], $c); if ($c && trim($fv) === '') { if ($fk === 'title') throw new ZernioException(t('سيصبح عنوان المنشور فارغًا بعد الاستبدال، فلم نغيّره.')); unset($pl['platformSpecificData'][$fk]); } else $pl['platformSpecificData'][$fk] = $fv; $n += $c; } } // التعليق الأول والعنوان
                unset($pl);
                if (!$n) throw new ZernioException(t('الكلمة مش موجودة في المنشور ده.'));
                if (trim($new) === '') throw new ZernioException(t('النص مينفعش يكون فاضي.'));
                $payload = ['content' => $new, 'platforms' => $pls, 'timezone' => site_timezone()];
                if (!empty($p['scheduledFor'])) { $payload['scheduledFor'] = ps_utc(new DateTime((string)$p['scheduledFor'])); } // نفس الميعاد بالظبط (UTC)
                if ($m = ps_media($p)) $payload['mediaItems'] = $m;
                pub_update_post($z, $id, $payload, $p); log_activity('post.replace', $id . ' x' . $n);
            } elseif ($op === 'text') {
                $txt = trim((string)($_POST['content'] ?? ''));
                if ($txt === '') throw new ZernioException(t('النص مينفعش يكون فاضي.'));
                if (in_array((string)($p['status'] ?? ''), ['published', 'publishing'], true)) throw new ZernioException(t('نُشر المنشور بالفعل. عدّله من صفحة التعديل على كل منصة.'));
                if (mb_strlen($txt) > 10000) throw new ZernioException(t('النص أطول من 10000 حرف.'));
                $pls = ps_platforms($p); $own = 0; // النص الخاص بحساب يُنشر بدل النص الأساسي: يُغيَّر إن طُلب، وإلا يُذكر أنه بقي
                foreach ($pls as &$pl) if (!empty($pl['customContent'])) { if (!empty($_POST['cust'])) $pl['customContent'] = $txt; else $own++; }
                unset($pl); if ($own) $kept[] = $id;
                $payload = ['content' => $txt, 'platforms' => $pls, 'timezone' => site_timezone()];
                if (!empty($p['scheduledFor'])) { $payload['scheduledFor'] = ps_utc(new DateTime((string)$p['scheduledFor'])); } // نفس الميعاد بالظبط (UTC)
                if ($m = ps_media($p)) $payload['mediaItems'] = $m;
                pub_update_post($z, $id, $payload, $p); ps_log_edit('post.update', $id, $p, $txt);
            } elseif ($op === 'repost') {
                if (!can('posts.create')) throw new ZernioException(t('مالكش صلاحية تفتح الصفحة دي. اطلبها من صاحب الشركة.'));
                $base = DateTime::createFromFormat('Y-m-d\TH:i', (string)($_POST['when'] ?? ''), $tz);
                if (!$base) throw new ZernioException(t('اختار تاريخ ووقت النشر.'));
                $gap = max(0, min(60, (int)($_POST['gap'] ?? 0)));
                $dt = (clone $base)->modify('+' . ($gap * (max(0, min(5000, (int)($_POST['off'] ?? 0))) + (int)array_search($id, $ids, true))) . ' day');
                if ($dt < new DateTime('now', $tz)) throw new ZernioException(t('وقت النشر لازم يكون في المستقبل.'));
                $k = $id . ' ' . $dt->format('Y-m-d H:i'); $again('post.repost', $k, 3600); ps_repost($z, $id, $dt); log_activity('post.repost', $k);
            } elseif ($op === 'retry') {
                if (!in_array((string)($p['status'] ?? ''), ['failed', 'partial'], true)) throw new ZernioException(t('هذا المنشور ليس فاشلًا. حدّث الصفحة.'));
                pub_retry_post($z, $id); log_activity('post.retry', $id);
            } elseif ($op === 'dup') {
                $again('post.duplicate', $id, 15); ps_duplicate($z, $id); log_activity('post.duplicate', $id);
            } elseif ($op === 'copyshift') { // #22 نسخ الأسبوع: نسخة من المنشور بعد N يوم في نفس الساعة
                if (!can('posts.create')) throw new ZernioException(t('مالكش صلاحية تفتح الصفحة دي. اطلبها من صاحب الشركة.'));
                if (empty($p['scheduledFor'])) throw new ZernioException(t('هذا المنشور غير مجدول.'));
                $dt = new DateTime((string)$p['scheduledFor']); $dt->setTimezone($tz); $dt->modify('+' . max(1, min(60, (int)($_POST['n'] ?? 7))) . ' day');
                $k = $id . ' ' . $dt->format('Y-m-d H:i'); $again('post.copy_week', $k, 3600); ps_repost($z, $id, $dt); log_activity('post.copy_week', $k);
            } elseif ($op === 'from_draft') { // #17 املا الفراغات: المسودة تتجدول في ميعاد فاضي (نسخة مجدولة والمسودة تتمسح)
                if ((string)($p['status'] ?? '') !== 'draft') throw new ZernioException(t('لم يعد هذا المنشور مسودة. حدّث الصفحة.'));
                $dt = DateTime::createFromFormat('Y-m-d\TH:i', (string)($_POST['when'] ?? ''), $tz);
                if (!$dt || $dt < new DateTime('now', $tz)) throw new ZernioException(t('وقت النشر لازم يكون في المستقبل.'));
                $nid = ps_repost($z, $id, $dt); log_activity('post.fill_gap', $id . ' ' . $dt->format('Y-m-d H:i'));
                if ($nid === '') throw new ZernioException(t('لم يصل رقم النسخة المجدولة. تأكد من تبويب «مجدول» قبل المحاولة مرة أخرى حتى لا تتكرر.'));
                foreach (['post_tags', 'post_notes'] as $tb) { try { db()->prepare("UPDATE $tb SET post_id = ? WHERE workspace_id = ? AND post_id = ?")->execute([$nid, (int)ws('id'), $id]); } catch (Throwable $e) {} } // الوسوم والملاحظات تنتقل مع المنشور
                $gone = false; for ($k = 0; $k < 2 && !$gone; $k++) { try { $z->deletePost($id); $gone = true; } catch (ZernioException $e) { $gone = (int)$e->status === 404; } }
                if (!$gone) throw new ZernioException(t('جُدولت النسخة، لكن تعذّر حذف المسودة الأصلية. احذفها يدويًّا حتى لا تتكرر.'));
            } else {
                throw new ZernioException(t('هذه العملية غير معروفة. حدّث الصفحة ثم حاول مرة أخرى.'));
            }
            $ok[] = $id; if ($dt instanceof DateTime && ps_blackout($dt)) $warn[] = $id;
        } catch (Throwable $ex) { $fail[$id] = ps_err_w($ex); }
        if ($lk) ps_unlock('post:' . $id);
    }
    exit(json_encode(['ok' => $ok, 'failed' => $fail ?: new stdClass(), 'kept' => $kept, 'warn' => $warn], JSON_UNESCAPED_UNICODE));
}

// حذف من غير تحميل الصفحة (JSON)، أو بالطريقة العادية لو الجافاسكربت مش شغال
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $z && in_array($_POST['action'] ?? '', ['delete', 'delete_json'], true)) {
    $json = ($_POST['action'] ?? '') === 'delete_json';
    $ids = $json ? array_slice(array_filter(array_map('strval', (array)($_POST['ids'] ?? []))), 0, 50) : [(string)($_POST['id'] ?? '')];
    if (!can('posts.manage')) {
        if ($json) { header('Content-Type: application/json'); http_response_code(403); exit(json_encode(['error' => t('مالكش صلاحية تفتح الصفحة دي. اطلبها من صاحب الشركة.')], JSON_UNESCAPED_UNICODE)); }
        flash('error', t('مالكش صلاحية تفتح الصفحة دي. اطلبها من صاحب الشركة.')); redirect(url('posts'));
    }
    $ok = []; $fail = []; $back = 0; @ignore_user_abort(true);
    foreach ($ids as $id) { @set_time_limit(90); $lk = false;
        if (!preg_match('/^[\w-]{1,64}$/', $id)) { $fail[$id === '' ? '-' : $id] = t('المنشور غير موجود في هذه الشركة.'); continue; }
        try { if (!($lk = ps_lock('post:' . $id))) throw new ZernioException(t('هذا المنشور قيد عملية أخرى الآن. انتظر لحظات ثم حدّث الصفحة.'));
            ps_own($z, $id); $z->deletePost($id); log_activity('post.delete', $id); $ok[] = $id; $back += ps_forget($id); }
        catch (Throwable $ex) { if ($ex instanceof ZernioException && (int)$ex->status === 404 && !isset($fail[$id])) { $back += ps_forget($id); } $fail[$id] = ps_err_w($ex); }
        finally { if ($lk) ps_unlock('post:' . $id); }
    }
    if ($json) { header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => $ok, 'back' => $back, 'failed' => $fail ?: new stdClass()], JSON_UNESCAPED_UNICODE)); }
    $fail ? flash('error', reset($fail)) : flash('success', t('تم حذف المنشور.') . ($back ? ' ' . t('عاد إلى خطته مسودة: %s.', $back) : ''));
    redirect(url('posts', array_filter(['status' => (string)($_GET['status'] ?? ''), 'view' => (string)($_GET['view'] ?? ''), 'sort' => (string)($_GET['sort'] ?? ''), 'q' => (string)($_GET['q'] ?? ''), 'n' => (int)($_GET['n'] ?? 0) > 1 ? (int)$_GET['n'] : ''])));
}

// حذف كل المنشورات المجدولة على دفعات (JSON): بنحذف دفعة صغيرة كل نداء والجافاسكربت بيكرر لحد ما يخلص
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $z && ($_POST['action'] ?? '') === 'purge_scheduled') {
    header('Content-Type: application/json; charset=utf-8');
    if (!can('posts.manage')) { http_response_code(403); exit(json_encode(['ok' => false, 'error' => t('مالكش صلاحية.')], JSON_UNESCAPED_UNICODE)); }
    @set_time_limit(300); @ignore_user_abort(true);
    // ما تعذّر حذفه في نداء سابق يُتخطى، فلا يقف الحذف عنده وتبقى البقية
    $skip = array_fill_keys(array_slice(array_map('strval', (array)($_POST['skip'] ?? [])), 0, 2000), 1); $todo = []; $left = 0; $locked = 0;
    $pg0 = max(1, min(1000, (int)($_POST['pg'] ?? 1))); $next = 0; $lk0 = 0; // نبدأ من أول صفحة فيها ما يُحذف: ما قبلها مقفل أو متعذّر وعُدّ من قبل
    try {
        for ($pg = $pg0; $pg < $pg0 + 40; $pg++) { if (!$todo) { $next = $pg; $lk0 = $locked; }
            $l = (array)($z->posts(['status' => 'scheduled', 'limit' => 100, 'page' => $pg, 'sortBy' => 'scheduled-asc', 'profileId' => zernio_profile()])['posts'] ?? []); if (!$l) break;
            foreach ($l as $p) { $id = (string)($p['_id'] ?? ''); if (!preg_match('/^[\w-]{1,64}$/', $id) || isset($skip[$id])) continue; if (!ps_allowed($p, true)) { $locked++; continue; } if (count($todo) < 40) $todo[$id] = 1; else { $left++; break 2; } }
            if (count($l) < 100 && !(method_exists($z, 'isMulti') && $z->isMulti())) break;
            if ($pg === $pg0 + 39) $left++; // بقيت صفحات لم تُقرأ
        }
    } catch (Throwable $ex) {
        exit(json_encode(['ok' => false, 'error' => ps_err_w($ex), 'ratelimited' => $ex instanceof ZernioException && (int)$ex->status === 429], JSON_UNESCAPED_UNICODE));
    }
    $deleted = 0; $rl = false; $fail = [];
    foreach (array_keys($todo) as $id) { $id = (string)$id;
        try { usleep(200000); $z->deletePost($id); $deleted++; log_activity('post.delete', $id); ps_forget($id); } // مهلة قصيرة حتى لا نبلغ حد الخدمة
        catch (ZernioException $ex) { if ((int)$ex->status === 429) { $rl = true; break; } if ((int)$ex->status === 404) { ps_forget($id); } $fail[$id] = ps_err_w($ex); }
        catch (Throwable $ex) { $fail[$id] = ps_err_w($ex); }
    }
    exit(json_encode(['ok' => true, 'deleted' => $deleted, 'more' => $rl || $left > 0, 'ratelimited' => $rl, 'locked' => $locked, 'pg' => $next ?: $pg0, 'lk' => $lk0, 'failed' => $fail ?: new stdClass()], JSON_UNESCAPED_UNICODE));
}

$status = (string)($_GET['status'] ?? '');
$q = trim((string)($_GET['q'] ?? '')); // نص البحث يُحمَل في الروابط ليبقى بعد التنقل (التطبيق على العميل)
$validStatus = ['', 'scheduled', 'published', 'draft', 'failed', 'partial', 'cancelled'];
if (!in_array($status, $validStatus, true)) $status = '';
// صفحة واحدة بعرضين (قائمة / تقويم): بنفتكر آخر عرض اختاره المستخدم
if (isset($_GET['view'])) $_SESSION['posts_view'] = $_GET['view'] === 'cal' ? 'cal' : 'list';
$view = ($_GET['view'] ?? ($_SESSION['posts_view'] ?? 'list')) === 'cal' ? 'cal' : 'list';
$pageNo = max(1, (int)($_GET['n'] ?? 1));
// الترتيب على كل المنشورات (مش الصفحة الحالية بس): بنجيب الكل (لحد 1000) ونرتب هنا
$sort = in_array($_GET['sort'] ?? '', ['new', 'old', 'soon', 'late', 'st', 'plat', 'eng', 'rate', 'imp', 'likes', 'cm'], true) ? $_GET['sort'] : '';
$deep = $q !== '' && !empty($_GET['deep']) && $view === 'list'; // البحث في كل المنشورات لا في المعروض فقط
$qf = preg_match('/^[\w-]{1,64}$/', in_str($_GET, 'queue', 70)) ? in_str($_GET, 'queue', 70) : ''; $qfN = ''; if ($qf !== '') { $status = 'scheduled'; $view = 'list'; } // منشورات طابور واحد
$full = $view === 'list' && ($sort !== '' || $qf !== '' || $deep || acc_allowed() !== null); // هذه الحالات تحتاج القائمة كاملة قبل التقسيم
$capped = 0; $calPartial = false;
$posts = []; $openP = preg_match('/^[\w-]{1,64}$/', in_str($_GET, 'open', 70)) ? in_str($_GET, 'open', 70) : '';
$pages = 1;
$total = null;
$apiError = null;
$accounts = [];

$fixture = getenv('POSTS_FIXTURE') ?: (getenv('UI_FIXTURES') ? getenv('UI_FIXTURES') . '/posts.json' : ''); // بيئة الاختبار فقط
if ($z && $fixture && is_file($fixture)) {
    $fx = json_decode((string)file_get_contents($fixture), true) ?: [];
    foreach ($fx['posts'] ?? [] as $p) if ($status === '' || ($p['status'] ?? '') === $status) $posts[] = $p;
    foreach ($fx['accounts'] ?? [] as $acc) $accounts[$acc['_id']] = ['name' => $acc['displayName'] ?? '', 'pic' => '', 'plat' => $acc['platform'] ?? ''];
    $total = count($posts);
    $psPer = (int)($fx['per_page'] ?? 0);
    if ($view === 'list' && !$sort && ($per = $psPer) > 0) { $pages = (int)ceil($total / $per); $posts = array_slice($posts, ($pageNo - 1) * $per, $per); } // اختبار الصفحات
} elseif ($z) {
    require_once __DIR__ . '/../views/wait.php'; page_wait_on(t('المنشورات'), 'posts', 'posts');
    // كل طلبات الصفحة لـ Zernio مع بعض (كانت 7 طلبات ورا بعض = ثواني كتير)
    if (method_exists($z, 'prefetch')) { try {
        $pf = zernio_profile();
        $mt = mi_cache_get('ps_metrics_' . (int)ws('id'), 1800); $mtFresh = $mt && !isset($_GET['refresh']);
        $z->prefetch(array_values(array_filter([
            $view === 'cal' || $full ? null : ['/v1/posts', ['status' => $status ?: null, 'page' => $pageNo, 'limit' => 24, 'sortBy' => $status === 'scheduled' ? 'scheduled-asc' : 'created-desc', 'profileId' => $pf]],
            ['/v1/accounts', ['profileId' => $pf, 'category' => 'social']],
            $view === 'cal' ? ['/v1/posts', ['status' => 'scheduled', 'limit' => 100, 'page' => 1, 'sortBy' => 'scheduled-asc', 'profileId' => $pf]] : null,
            $view === 'cal' && $status !== 'scheduled' ? ['/v1/posts', ['status' => $status ?: null, 'limit' => 100, 'page' => 1, 'sortBy' => 'created-desc', 'profileId' => $pf]] : null,
            $full ? ['/v1/posts', ['status' => $status ?: null, 'page' => 1, 'limit' => 100, 'sortBy' => $status === 'scheduled' ? 'scheduled-asc' : 'created-desc', 'profileId' => $pf]] : null,
            ($mtFresh || !module_enabled('analytics') || !can('analytics.view')) ? null : ['/v1/analytics', ['limit' => 100, 'page' => 1, 'sortBy' => 'date', 'order' => 'desc', 'profileId' => $pf]],
        ])));
    } catch (Throwable $e) {} }
    try {
        if ($view === 'cal') {
            // التقويم: المجدول (الجاي) + آخر المنشور، لحد 100 من كل نوع
            $tzc = new DateTimeZone(site_timezone());
            $calFrom = (new DateTime('first day of this month', $tzc))->setTime(0, 0)->modify('-7 day');
            $calTo = (new DateTime('last day of next month', $tzc))->setTime(23, 59, 59)->modify('+7 day');
            $a = ps_cal_scheduled($z, $calFrom->getTimestamp(), $calTo->getTimestamp());
            [$b, $calPartial] = $status === 'scheduled' ? [[], false] : ps_cal_other($z, $calFrom->getTimestamp(), $calTo->getTimestamp(), $status, true);
            $seen = [];
            foreach (array_merge($a, $b) as $p) { $id = (string)($p['_id'] ?? ''); if ($id === '' || isset($seen[$id])) continue; $seen[$id] = 1; if (($status === '' || ($p['status'] ?? '') === $status) && ps_allowed($p)) $posts[] = $p; }
        } else {
            if ($full) {
                [$posts, $allN0] = ps_fetch_all($z, $status, $status === 'scheduled' ? 'scheduled-asc' : 'created-desc'); if ($allN0 > count($posts)) $capped = $allN0;
                $posts = array_values(array_filter($posts, 'ps_allowed'));
                if ($qf !== '') { $qz = (string)current_profile_id($z); $qq = pub_queues($z, $qz); $qfD = false; foreach ($qq as $q1) if ((string)$q1['_id'] === $qf) { $qfD = !empty($q1['isDefault']); $qfN = (string)($q1['name'] ?? '') !== '' ? (string)$q1['name'] : t('بلا اسم'); } $qm = pub_queue_members($z, $qz, $qq, false)[$qf] ?? []; $posts = array_values(array_filter($posts, function ($p) use ($qm, $qf, $qfD) { if (isset($qm[(string)($p['_id'] ?? '')])) return true; return !empty($p['queuedFromProfile']) && ((string)($p['queueId'] ?? '') === $qf || (empty($p['queueId']) && $qfD)); /* منشور على أكثر من اتصال: رقمه رقم أول جزء */ })); }
                if ($deep) { $ql = mb_strtolower($q); $posts = array_values(array_filter($posts, function ($p) use ($ql) { return mb_strpos(mb_strtolower((string)($p['content'] ?? '')), $ql) !== false; })); }
                $r = ['pagination' => ['pages' => 1, 'total' => count($posts)]];
            } else
            $r = $z->posts(['status' => $status ?: null, 'page' => $pageNo, 'limit' => 24, 'sortBy' => $status === 'scheduled' ? 'scheduled-asc' : 'created-desc', 'profileId' => zernio_profile()]);
            $posts = $full ? $posts : ($r['posts'] ?? []);
            $pages = max(1, (int)($r['pagination']['pages'] ?? 1));
            $total = isset($r['pagination']['total']) ? (int)$r['pagination']['total'] : null;
        }
        foreach (acc_filter($z->accounts(zernio_profile())) as $acc) $accounts[$acc['_id']] = ['name' => $acc['displayName'] ?? $acc['username'] ?? '', 'pic' => acc_pic($acc), 'plat' => $acc['platform'] ?? ''];
    } catch (ZernioException $ex) {
        $apiError = pub_err_text($ex->getMessage());
    }
}

// أرقام التفاعل للمنشورات اللي اتنشرت (من التحليلات، قراءة بس، متخزنة 10 دقايق)
$metrics = [];
$fxa = getenv('UI_FIXTURES') ? getenv('UI_FIXTURES') . '/analytics_posts.json' : '';
$apiRows = [];
if ($fxa && is_file($fxa)) $apiRows = (array)(json_decode((string)file_get_contents($fxa), true)['posts'] ?? []);
elseif ($z && !$apiError && module_enabled('analytics') && can('analytics.view') && function_exists('an_posts')) {
    $perfSort = in_array($sort, ['eng', 'rate', 'imp', 'likes', 'cm'], true); $ck = 'ps_metrics_' . (int)ws('id') . ($perfSort ? '_5' : ''); // الترتيب بالأداء يحتاج أرقامًا أقدم من آخر 100
    if (!isset($_GET['refresh']) && is_array($mc = mi_cache_get($ck, 1800))) $apiRows = $mc['d']; // أرقام التفاعل (فيها X وهي الأغلى): نص ساعة
    else {
        try { for ($ap = 1; $ap <= ($perfSort ? 5 : 1); $ap++) { $ar = (array)(an_posts($z, ['limit' => 100, 'page' => $ap, 'sortBy' => 'date', 'order' => 'desc', 'profileId' => zernio_profile()])['posts'] ?? []); $apiRows = array_merge($apiRows, $ar); if (count($ar) < 100) break; } $mOk = true; } catch (Throwable $e) { $mOk = false; error_log('posts metrics: ' . $e->getMessage()); }
        if ($mOk) mi_cache_put($ck, ['t' => time(), 'd' => array_map(function ($r) { return ['_id' => $r['_id'] ?? '', 'platforms' => array_map(function ($pl) { return ['platformPostId' => $pl['platformPostId'] ?? '']; }, (array)($r['platforms'] ?? [])), 'platformPostId' => $r['platformPostId'] ?? '', 'analytics' => (array)($r['analytics'] ?? [])]; }, $apiRows)]); // نسخة واحدة للشركة، لا في جلسة كل مستخدم. القراءة الناقصة لا تُحفظ
    }
}
$engAll = [];
foreach ($apiRows as $r) {
    $m = (array)($r['analytics'] ?? []); if (!$m) continue;
    $row = ['imp' => (int)($m['impressions'] ?? $m['views'] ?? 0), 'reach' => (int)($m['reach'] ?? 0), 'likes' => (int)($m['likes'] ?? 0), 'comments' => (int)($m['comments'] ?? 0), 'shares' => (int)($m['shares'] ?? 0), 'saves' => (int)($m['saves'] ?? 0)];
    $row['eng'] = $row['likes'] + $row['comments'] + $row['shares'] + $row['saves'];
    $row['rate'] = $row['imp'] > 0 ? round($row['eng'] / $row['imp'] * 100, 1) : null;
    $keys = array_filter(array_merge([(string)($r['_id'] ?? ''), (string)($r['platformPostId'] ?? '')], array_map(function ($pl) { return (string)($pl['platformPostId'] ?? ''); }, (array)($r['platforms'] ?? []))));
    foreach ($keys as $k) $metrics[$k] = $row;
    if ($row['eng'] > 0) $engAll[] = $row['eng'];
}
rsort($engAll); $topCut = count($engAll) >= 5 ? $engAll[max(0, (int)ceil(count($engAll) * 0.1) - 1)] : PHP_INT_MAX; // أعلى 10% من كل المنشورات، لا من الصفحة المعروضة

$noNums = 0;
if (($sort || $full) && $view === 'list') {
    $mOf = function ($p) use ($metrics) { if (isset($metrics[$p['_id'] ?? ''])) return $metrics[$p['_id']]; foreach ((array)($p['platforms'] ?? []) as $pl) if (!empty($pl['platformPostId']) && isset($metrics[$pl['platformPostId']])) return $metrics[$pl['platformPostId']]; return null; };
    $tOf = function ($p) { return strtotime((string)($p['scheduledFor'] ?? $p['publishedAt'] ?? $p['createdAt'] ?? '')) ?: 0; };
    $now = time(); $R = ['failed' => 0, 'partial' => 0, 'scheduled' => 1, 'draft' => 2, 'published' => 3];
    $pfOf = function ($p) { return (string)(((array)($p['platforms'] ?? []))[0]['platform'] ?? ''); };
    if (in_array($sort, ['eng', 'rate', 'imp', 'likes', 'cm'], true)) foreach ($posts as $p0) if ($mOf($p0) === null && ($p0['status'] ?? '') === 'published') $noNums++;
    if ($sort) usort($posts, function ($a, $b) use ($sort, $mOf, $tOf, $now, $R, $pfOf) {
        $ta = $tOf($a); $tb = $tOf($b);
        if (in_array($sort, ['eng', 'rate', 'imp', 'likes', 'cm'], true)) { $k = $sort === 'cm' ? 'comments' : $sort; $ma = $mOf($a); $mb = $mOf($b); return (($mb[$k] ?? -1) <=> ($ma[$k] ?? -1)) ?: ($tb <=> $ta); }
        if ($sort === 'st') return (($R[$a['status'] ?? ''] ?? 4) <=> ($R[$b['status'] ?? ''] ?? 4)) ?: ($tb <=> $ta);
        if ($sort === 'plat') return strcmp($pfOf($a), $pfOf($b)) ?: ($tb <=> $ta);
        if ($sort === 'soon' || $sort === 'late') { $fa = $ta >= $now; $fb = $tb >= $now; if ($fa !== $fb) return $fa ? -1 : 1; return $fa ? ($sort === 'soon' ? $ta <=> $tb : $tb <=> $ta) : $tb <=> $ta; }
        return $sort === 'old' ? $ta <=> $tb : $tb <=> $ta;
    });
    $per = !empty($psPer) ? $psPer : 24; $total = count($posts); $pages = max(1, (int)ceil($total / $per)); $pageNo = min($pageNo, $pages); $posts = array_slice($posts, ($pageNo - 1) * $per, $per);
}

$tagsMap = (function_exists('an_tags_available') && an_tags_available()) ? an_tags_map() : [];
$egMap = []; try { $egq = db()->prepare('SELECT post_id, every_days FROM post_evergreen WHERE workspace_id = ?'); $egq->execute([(int)ws('id')]); foreach ($egq->fetchAll() as $r) $egMap[$r['post_id']] = (int)$r['every_days']; } catch (Throwable $e) {}
$counts = [];
if ($z && $fixture && is_file($fixture)) {
    $counts = ['scheduled' => 0, 'failed' => 0, 'draft' => 0, 'published' => 0];
    foreach ((array)(json_decode((string)file_get_contents($fixture), true)['posts'] ?? []) as $p) { $k = (string)($p['status'] ?? ''); $counts[$k] = ($counts[$k] ?? 0) + 1; }
} elseif ($z && !$apiError) $counts = ps_counts_kept($z); // إن لم تكن محفوظة تُطلب بعد ظهور القائمة
if ($z && !$fixture && !$apiError && $view === 'list' && $status === '' && !$deep && $pageNo === 1 && $pages === 1 && !$capped && empty($z->partial)) { // كل المنشورات أمامه: الأرقام منها مباشرة
    $counts = array_fill_keys(['scheduled', 'failed', 'draft', 'published', 'partial', 'cancelled'], 0); foreach ($posts as $p) { $k = (string)($p['status'] ?? ''); if (isset($counts[$k])) $counts[$k]++; }
    $_SESSION[ps_counts_key()] = ['t' => time(), 'v' => method_exists($z, 'postsVersion') ? $z->postsVersion() : '', 'd' => $counts];
}

if ($z && function_exists('page_wait_done')) page_wait_done('posts', $apiError);
if ($openP !== '' && $z && $view === 'list' && !in_array($openP, array_column($posts, '_id'), true)) { try { array_unshift($posts, ps_own($z, $openP, false)); } catch (Throwable $e) { flash('error', ps_err($e)); $openP = ''; } } // فتح منشور من إشعار ولو لم يكن في هذه الصفحة
render(t('المنشورات'), 'posts', function () use ($qf, $qfN, $z, $openP, $posts, $pages, $pageNo, $status, $view, $total, $apiError, $accounts, $counts, $metrics, $tagsMap, $sort, $q, $deep, $capped, $noNums, $topCut, $calPartial, $egMap) {
    $may = function (string $pg) { $pr = page_permission($pg); return $pr === null || can($pr); }; $mk = can('posts.create');
    if (!$z) { no_api_box(); return; }
    if (!empty($z->partial)) echo '<div class="rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm p-3 mb-4">' . e(t('خدمة Zernio مزدحمة الآن ولم تصل كل المنشورات، فالأرقام والتقويم ناقصة مؤقتًا (لم تُحذف). حدّث الصفحة بعد دقيقة.')) . '</div>';
    // رابط العودة من صفحة التعديل يحافظ على حالة القائمة (التبويب/الفرز/الفلاتر/الصفحة)
    $part = isset($_GET['part']) && $view === 'list'; if ($part) ob_start(); // «عرض المزيد»: البطاقات وبياناتها وحدها
    $editRet = 'index.php?' . (preg_replace('/&part=1/', '', $_SERVER['QUERY_STRING'] ?? '') ?: 'p=posts');
    $tabs = ['' => t('الكل'), 'scheduled' => t('مجدول'), 'published' => t('تم النشر'), 'draft' => t('مسودات'), 'partial' => t('نُشر جزئيًّا'), 'failed' => t('فشل'), 'cancelled' => t('ملغى')];
    $stCls = ['scheduled' => 'bg-brand-50 text-brand-700', 'published' => 'bg-lime-100 text-lime-700', 'draft' => 'bg-ink-100 text-ink-600', 'failed' => 'bg-red-100 text-red-700', 'partial' => 'bg-amber-100 text-amber-800', 'publishing' => 'bg-cyan-100 text-cyan-700', 'pending_approval' => 'bg-amber-100 text-amber-800', 'cancelled' => 'bg-ink-100 text-ink-500'];
    $plats = []; foreach ($posts as $p) foreach ($p['platforms'] ?? [] as $pl) { $k = (string)($pl['platform'] ?? ''); if ($k !== '') $plats[$k] = ($plats[$k] ?? 0) + 1; }
    $data = [];
    $pdata = [];
    ?>
    <?php // شريط الحالات: العدد + الفلتر في نفس المكان (بدل الكروت والتابات والتنبيه المكرر)
      $stMeta = ['' => [t('الكل'), 'layers', 'text-ink-900'], 'scheduled' => [t('مجدول'), 'calendar', 'text-brand-700'], 'published' => [t('تم النشر'), 'check', 'text-lime-700'], 'draft' => [t('مسودات'), 'file', 'text-ink-700'], 'failed' => [t('فشل'), 'alert', 'text-red-600']];
      if (!$counts || !empty($counts['partial']) || $status === 'partial') $stMeta['partial'] = [t('نُشر جزئيًّا'), 'alert', 'text-amber-800'];
      if (!$counts || !empty($counts['cancelled']) || $status === 'cancelled') $stMeta['cancelled'] = [t('ملغى'), 'x', 'text-ink-500'];
      $allN = $counts ? array_sum(array_map('intval', $counts)) : null; ?>
    <header class="psx-hero">
      <div class="psx-hi"><?= ui_icon('calendar', 'w-6 h-6') ?></div>
      <div class="min-w-0"><p><?= e(t('كل منشوراتك المجدولة والمنشورة والمسودات في مكان واحد، بالقائمة أو بالتقويم.')) ?></p></div>
      <?php pa_start(); ?><div class="psx-acts">
        <?php if ($may('content_plan')): ?><a href="<?= e(url('content_plan')) ?>" class="btn-ghost !h-10"><?= ui_icon('spark', 'w-4 h-4') ?><?= e(t('إنشاء المحتوى')) ?></a><?php endif; ?>
        <?php if ($mk): ?><a href="<?= e(url('compose')) ?>" class="btn-primary !h-10"><?= ui_icon('plus', 'w-4 h-4') ?><?= e(t('منشور جديد')) ?></a><?php endif; ?>
      </div>
<?php pa_end(); ?>    </header>
    <nav class="psx-st mb-3" aria-label="<?= e(t('الحالة')) ?>">
      <?php foreach ($stMeta as $k => [$lbl, $ic, $col]): $n = $k === '' ? $allN : ($counts[$k] ?? null); $on = $status === $k; $bad = $k === 'failed' && (int)$n > 0; ?>
        <a<?= !$counts && !$on && in_array($k, ['partial', 'cancelled'], true) ? ' style="display:none"' : '' ?> href="<?= e(url('posts', array_filter(['status' => $k, 'view' => $view === 'cal' ? 'cal' : '', 'q' => $q]))) ?>" <?= $on ? 'aria-current="page"' : '' ?>
           class="ui-kpi<?= $on ? ' on' : '' ?><?= $bad ? ' ix-bad' : '' ?>">
          <b data-cnt="<?= e($k === '' ? 'all' : $k) ?>"><?= $n === null ? '-' : (int)$n ?></b><span class="flex items-center gap-1.5"><?= ui_icon($ic, 'w-4 h-4 shrink-0') ?><?= e($lbl) ?></span><?php if ($k === 'failed' && !$on): ?><span class="psx-fix<?= $bad ? '' : ' hidden' ?>"><?= e(t('اعرضها وأصلحها')) ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="flex flex-wrap items-center gap-2 mb-4">
      <div class="relative flex-1 min-w-[12rem]">
        <span class="absolute inset-y-0 start-3 grid place-items-center text-ink-400 pointer-events-none"><?= ui_icon('search', 'w-4 h-4') ?></span>
        <input type="search" id="ps-q" aria-label="<?= e(t('ابحث في المنشورات...')) ?>" class="input !mt-0 !h-10 !py-0 ps-9 text-sm" placeholder="<?= e(t('ابحث في المنشورات...')) ?> (/)" dir="auto">
      </div>
      <div class="tb p-0.5 gap-0.5" id="ps-view">
        <a href="<?= e(url('posts', array_filter(['status' => $status, 'view' => 'list', 'q' => $q, 'sort' => $sort]))) ?>" class="h-9 px-2.5 rounded-lg flex items-center gap-1.5 text-xs <?= $view === 'list' ? 'bg-white shadow-sm text-ink-900 font-medium' : 'text-ink-600 hover:bg-ink-100' ?>" title="V"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" viewBox="0 0 24 24"><path d="M4 5h16v6H4zM4 15h16v4H4z"/></svg><?= e(t('قائمة')) ?></a>
        <a href="<?= e(url('posts', array_filter(['status' => $status, 'view' => 'cal', 'q' => $q, 'sort' => $sort]))) ?>" class="h-9 px-2.5 rounded-lg flex items-center gap-1.5 text-xs <?= $view === 'cal' ? 'bg-white shadow-sm text-ink-900 font-medium' : 'text-ink-600 hover:bg-ink-100' ?>" title="V"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" viewBox="0 0 24 24"><path d="M4 6h16v14H4zM4 10h16M9 3v4M15 3v4"/></svg><?= e(t('تقويم')) ?></a>
      </div>
 <?php if ($view === 'list'): ?>
      <div class="tb p-0.5 gap-0.5" role="group" aria-label="<?= e(t('طريقة العرض')) ?>">
        <button type="button" data-dens="cards" class="ps-dens h-9 px-2.5 rounded-lg text-xs" title="<?= e(t('كروت')) ?>"><?= ui_icon('grid', 'w-4 h-4') ?></button>
        <button type="button" data-dens="rows" class="ps-dens h-9 px-2.5 rounded-lg text-xs" title="<?= e(t('مضغوط')) ?>"><?= ui_icon('list', 'w-4 h-4') ?></button>
      </div>
 <select id="ps-sort" class="tb !h-10 px-2 text-xs" aria-label="<?= e(t('ترتيب')) ?>">
        <option value=""><?= e(t('الترتيب الافتراضي')) ?></option>
        <option value="new"<?= $sort === 'new' ? ' selected' : '' ?>><?= e(t('الأحدث')) ?></option>
        <option value="old"><?= e(t('الأقدم')) ?></option>
        <option value="soon"><?= e(t('موعد النشر: الأقرب أولًا')) ?></option>
        <option value="late"><?= e(t('موعد النشر: الأبعد أولًا')) ?></option>
        <option value="st"><?= e(t('حسب الحالة (الفاشل أولًا)')) ?></option>
        <option value="plat"><?= e(t('حسب المنصة')) ?></option>
        <?php if ($metrics): ?><optgroup label="<?= e(t('الأداء')) ?>"><option value="eng"><?= e(t('الأعلى تفاعل')) ?></option><option value="rate"><?= e(t('أعلى نسبة تفاعل')) ?></option><option value="imp"><?= e(t('الأكثر مشاهدة')) ?></option><option value="likes"><?= e(t('الأكثر إعجابًا')) ?></option><option value="cm"><?= e(t('الأكثر تعليقًا')) ?></option></optgroup><?php endif; ?>
      </select>
 <?php endif; ?>
      <button type="button" popovertarget="ps-more" class="tb h-10 px-3 gap-1.5 text-xs" title="<?= e(t('أدوات إضافية')) ?>" aria-label="<?= e(t('أدوات إضافية')) ?>"><?= ui_icon('dots', 'w-4 h-4') ?><span class="hidden sm:inline"><?= e(t('أدوات')) ?></span></button>
      <div id="ps-more" popover class="m-0 w-64 rounded-2xl border border-ink-200 bg-white p-1.5 shadow-2xl text-sm">
        <?php if ($mk && $may('bulk')): ?><a href="<?= e(url('bulk')) ?>" data-modal="<?= e(url('bulk')) ?>" data-modal-reload class="flex items-center gap-2.5 rounded-xl px-3 py-2 hover:bg-ink-50"><?= ui_icon('upload', 'w-4 h-4 text-ink-500') ?><span><?= e(t('رفع منشورات من ملف CSV')) ?></span></a><?php endif; ?>
        <?php if ($may('content_plan')): ?><a href="<?= e(url('content_plan')) ?>" class="flex items-center gap-2.5 rounded-xl px-3 py-2 hover:bg-ink-50"><?= ui_icon('new', 'w-4 h-4 text-ink-500') ?><span><?= e(t('إنشاء المحتوى')) ?></span></a><?php endif; ?>
        <?php if ($may('content_bank')): ?><a href="<?= e(url('content_bank')) ?>" class="flex items-center gap-2.5 rounded-xl px-3 py-2 hover:bg-ink-50"><?= ui_icon('layers', 'w-4 h-4 text-ink-500') ?><span><?= e(t('مخزون المحتوى')) ?></span></a><?php endif; ?>
        <div class="my-1 border-t border-ink-100"></div>
        <?php if ($may('approvals') || can('posts.manage')): ?><a href="<?= e(url('approvals')) ?>" data-modal="<?= e(url('approvals')) ?>" data-modal-title="<?= e(t('الموافقات')) ?>" data-modal-reload class="flex items-center gap-2.5 rounded-xl px-3 py-2 hover:bg-ink-50"><?= ui_icon('check', 'w-4 h-4 text-ink-500') ?><span><?= e(t('الموافقات')) ?></span></a><?php endif; ?>
        <?php if ($may('post_log')): ?><a href="<?= e(url('post_log')) ?>" data-modal="<?= e(url('post_log')) ?>" data-modal-title="<?= e(t('سجل النشر')) ?>" class="flex items-center gap-2.5 rounded-xl px-3 py-2 hover:bg-ink-50"><?= ui_icon('clock', 'w-4 h-4 text-ink-500') ?><span><?= e(t('سجل النشر')) ?></span></a><?php endif; ?>
        <?php if ($may('queue')): ?><a href="<?= e(url('queue')) ?>" data-modal="<?= e(url('queue')) ?>" class="flex items-center gap-2.5 rounded-xl px-3 py-2 hover:bg-ink-50"><?= ui_icon('clock', 'w-4 h-4 text-ink-500') ?><span><?= e(t('مواعيد الطابور')) ?></span></a><?php endif; ?>
        <?php if ($view === 'list'): ?><button type="button" id="ps-csv" class="w-full flex items-center gap-2.5 rounded-xl px-3 py-2 hover:bg-ink-50 text-start"><?= ui_icon('download', 'w-4 h-4 text-ink-500') ?><span><?= e(t('تنزيل المنشورات الظاهرة بصيغة CSV')) ?></span></button><?php endif; ?>
        <div class="my-1 border-t border-ink-100"></div>
        <?php if (can('posts.manage')): ?><button type="button" id="ps-purge" class="w-full flex items-center gap-2.5 rounded-xl px-3 py-2 hover:bg-rose-50 text-start text-rose-600"><?= ui_icon('trash', 'w-4 h-4') ?><span><?= e(t('احذف كل المنشورات المجدولة')) ?></span></button><?php endif; ?>
        <button type="button" id="ps-help" class="w-full flex items-center gap-2.5 rounded-xl px-3 py-2 hover:bg-ink-50 text-start"><span class="w-4 text-center font-semibold text-ink-500">?</span><span><?= e(t('اختصارات الكيبورد')) ?></span></button>
      </div>
    </div>
    <?php if (count($plats) > 1 && $view !== 'cal' && count(array_unique(array_values($plats))) > 1): // نفس العدد لكل المنصات = كل منشور على كلهم، فالفلتر مالوش فايدة ?>
      <div class="flex flex-wrap items-center gap-1.5 mb-4" id="ps-pf">
        <?php foreach ($plats as $pk => $pn): ?><button type="button" data-pf="<?= e($pk) ?>" class="inline-flex items-center gap-1.5 rounded-full border border-ink-200 bg-white px-2.5 py-1 text-xs text-ink-600 hover:border-brand-300 transition"><?= platform_icon($pk, 'w-3.5 h-3.5') ?><?= e(platform_label($pk)) ?> <span class="tabular-nums text-ink-400"><?= $pn ?></span></button><?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php
      $accSeen = []; foreach ($posts as $p0) foreach ((array)($p0['platforms'] ?? []) as $pl0) { $a0 = pub_acc_id($pl0['accountId'] ?? ''); if ($a0 !== '' && isset($accounts[$a0])) $accSeen[$a0] = ($accSeen[$a0] ?? 0) + 1; }
      $tagSeen = []; foreach ($tagsMap as $tgs) foreach ($tgs as $tg) $tagSeen[$tg] = ($tagSeen[$tg] ?? 0) + 1; // كل منشورات الشركة، مش الصفحة دي بس
      arsort($tagSeen);
      // لو كل منصة عليها حساب واحد، أزرار الحسابات نسخة من أزرار المنصات بنفس الأرقام: مانعرضهاش
      $platOfAcc = []; foreach ($accSeen as $aid => $n) $platOfAcc[] = (string)($accounts[$aid]['plat'] ?? '');
      if (count($platOfAcc) === count(array_unique($platOfAcc))) $accSeen = [];
    ?>
    <?php if ($view === 'list' && (count($accSeen) > 1 || $tagSeen)): ?>
      <div class="flex flex-wrap items-center gap-1.5 mb-4 -mt-2" id="ps-af">
        <?php if (count($accSeen) > 1): foreach ($accSeen as $aid => $n): $ac = $accounts[$aid]; ?>
          <button type="button" data-acc="<?= e($aid) ?>" class="inline-flex items-center gap-1.5 rounded-full border border-ink-200 bg-white px-2.5 py-1 text-xs text-ink-600 hover:border-brand-300 transition"><?= platform_icon((string)$ac['plat'], 'w-3.5 h-3.5') ?><?= e($ac['name'] ?: '-') ?> <span class="tabular-nums text-ink-400"><?= $n ?></span></button>
        <?php endforeach; endif; ?>
        <?php foreach (array_slice($tagSeen, 0, 15, true) as $tg => $n): ?>
          <button type="button" data-tag="<?= e($tg) ?>" class="inline-flex items-center gap-1 rounded-full border border-violet-200 bg-violet-50/50 px-2.5 py-1 text-xs text-violet-700 hover:border-violet-400 transition">#<?= e($tg) ?> <span class="tabular-nums text-violet-400"><?= $n ?></span></button>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php if ($apiError) { error_box($apiError); return; } ?>

    <?php if ($qf !== ''): ?><p class="text-sm text-ink-700 mb-3" role="status"><?= e($qfN !== '' ? t('المنشورات المنتظرة في الطابور «%s»: %s', $qfN, (int)$total) : t('هذا الطابور غير موجود في شركتك، أو حُذف.')) ?> · <a class="link" href="<?= e(url('posts', ['status' => 'scheduled'])) ?>"><?= e(t('اعرض كل المجدول')) ?></a></p><?php endif; ?>
    <?php if ($deep): ?><p class="text-xs text-ink-600 mb-3"><?= e(t('نتائج البحث في كل المنشورات: %s', (int)$total)) ?> · <a class="link" href="<?= e(url('posts', array_filter(['status' => $status, 'view' => 'list', 'sort' => $sort]))) ?>"><?= e(t('مسح البحث')) ?></a></p><?php endif; ?>
    <?php if ($capped): ?><p class="text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2 mb-3"><?= e(t('لدى الشركة منشورات كثيرة (%s)، والنتائج هنا من أول 2000 منها. اختر تبويب حالة لتضييقها.', (int)$capped)) ?></p><?php endif; ?>
    <?php if ($noNums): ?><p class="text-xs text-ink-600 mb-3"><?= e(t('منشورات لا تتوفر أرقام أدائها فوُضعت في الآخر: %s', (int)$noNums)) ?></p><?php endif; ?>
    <div id="ps-scope" class="hidden text-xs text-ink-600 mb-3"><span><?= e(t('البحث في المنشورات المعروضة فقط.')) ?></span> <button type="button" id="ps-deep" class="link"><?= e(t('ابحث في كل المنشورات')) ?></button></div>
    <?php if (!$posts): ?>
      <div class="card p-12 text-center">
        <div class="w-16 h-16 mx-auto mb-4 rounded-3xl bg-gradient-to-br from-brand-600/10 to-cyan-500/10 text-brand-600 flex items-center justify-center"><svg class="w-8 h-8" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 013 3L7 19l-4 1 1-4z"/></svg></div>
        <?php $em = ['failed' => [t('لا توجد منشورات فاشلة 🎉'), t('نُشرت كل منشوراتك دون مشكلات.')], 'scheduled' => [t('لا توجد منشورات مجدولة'), t('جدول منشور، أو ارفع كمية مرة واحدة من ملف.')], 'draft' => [t('لا توجد مسودات'), t('أي منشور تحفظه كمسودة هيظهر هنا.')]][$status] ?? [t('لا توجد منشورات هنا.'), '']; ?>
        <p class="font-medium text-ink-900"><?= e($em[0]) ?></p>
        <?php if ($em[1]): ?><p class="text-sm text-ink-500 mt-1"><?= e($em[1]) ?></p><?php endif; ?>
        <div class="flex flex-wrap justify-center gap-2 mt-4">
          <?php if ($mk): ?><a href="<?= e(url('compose')) ?>" class="btn-primary"><?= e(t('منشور جديد')) ?></a>
          <a href="<?= e(url('bulk')) ?>" class="btn-ghost"><?= e(t('رفع بالجملة')) ?></a><?php else: ?><span class="text-sm text-ink-500"><?= e(t('لا تملك صلاحية إنشاء المنشورات. اطلبها من مالك الشركة.')) ?></span><?php endif; ?>
        </div>
      </div>
    <?php else: ?>

    <?php if ($view === 'list'): ?>
      <div id="ps-bar" class="hidden sticky top-20 z-20 mb-3 flex flex-wrap items-center gap-2 rounded-2xl border border-brand-200 bg-white/95 backdrop-blur shadow-lg px-3 py-2">
        <?php $bmk = can('posts.create'); $bmg = can('posts.manage'); $retry1 = in_array($status, ['failed', 'partial'], true); ?>
        <label class="text-xs text-ink-600 flex items-center gap-1.5 cursor-pointer min-h-[2.25rem]" title="<?= e(t('تحديد الكل')) ?>"><input type="checkbox" id="ps-all" class="w-4 h-4" aria-label="<?= e(t('تحديد الكل')) ?>"><b class="text-sm text-ink-900" id="ps-n">0</b><span><?= e(t('محدد')) ?></span></label>
        <?php ob_start(); if ($bmg): ?><button type="button" id="ps-bretry" class="ps-b"><?= ui_icon('refresh', 'w-4 h-4') ?><?= e(t('أعد محاولة الفاشل')) ?></button><?php endif; $rb = ob_get_clean(); if ($retry1) echo $rb; ?>
        <?php if ($bmg): ?>
          <span class="ps-bg"><input type="number" id="ps-sh-n" value="1" min="-365" max="365" aria-label="<?= e(t('مدة التأجيل')) ?>"><select id="ps-sh-u" aria-label="<?= e(t('وحدة التأجيل')) ?>"><option value="d"><?= e(t('يوم')) ?></option><option value="h"><?= e(t('ساعة')) ?></option></select><button type="button" id="ps-shift"><?= e(t('تأجيل')) ?></button></span>
        <?php endif; ?>
        <?php if ($bmk && function_exists('an_tags_available') && an_tags_available()): ?>
          <span class="ps-bg"><input id="ps-btag" class="ps-btg" placeholder="<?= e(t('وسم')) ?>" aria-label="<?= e(t('وسم')) ?>" list="ps-taglist"><button type="button" id="ps-btag-go"><?= e(t('أضف الوسم')) ?></button></span>
          <datalist id="ps-taglist"><?php foreach (array_keys($tagSeen) as $tg): ?><option value="<?= e($tg) ?>"><?php endforeach; ?></datalist>
        <?php endif; ?>
        <?php if ($bmk || $bmg): ?>
          <button type="button" class="ps-b" id="ps-bmore-b" popovertarget="ps-bmore"><?= ui_icon('dots', 'w-4 h-4') ?><?= e(t('المزيد')) ?></button>
          <div id="ps-bmore" popover class="m-0 w-72 rounded-2xl border border-ink-200 bg-white p-1.5 shadow-2xl text-sm">
            <?php if (!$retry1) echo $rb; ?>
            <?php if ($bmk): ?><button type="button" id="ps-bdup" class="ps-b"><?= ui_icon('copy', 'w-4 h-4') ?><?= e(t('نسخ كمسودات')) ?></button><?php endif; ?>
            <?php if ($bmg): ?><button type="button" id="ps-brep" class="ps-b"><?= ui_icon('refresh', 'w-4 h-4') ?><?= e(t('استبدال نص')) ?></button><?php endif; ?>
            <?php if ($bmk): ?><button type="button" id="ps-rp-t" class="ps-b" aria-expanded="false" aria-controls="ps-rp"><?= ui_icon('calendar', 'w-4 h-4') ?><?= e(t('جدولة نسخ جديدة')) ?></button>
            <div id="ps-rp" class="hidden space-y-2 px-3 py-2">
              <label class="block text-xs text-ink-600"><?= e(t('موعد أول نسخة')) ?><input type="datetime-local" data-dp-now id="ps-rp-at" class="input !mt-1 !h-9 !py-0 text-xs w-full" dir="ltr"></label>
              <label class="block text-xs text-ink-600"><?= e(t('عدد الأيام بين النسخ')) ?><input type="number" id="ps-rp-gap" value="2" min="0" max="60" class="input !mt-1 !h-9 !py-0 text-xs w-full"></label>
              <button type="button" id="ps-rp-go" class="btn-primary !text-xs w-full justify-center"><?= e(t('جدولة النسخ')) ?></button>
            </div><?php endif; ?>
          </div>
        <?php endif; ?>
        <?php if ($bmg): ?><button type="button" id="ps-bulkdel" class="ps-b ps-bd ms-auto"><?= ui_icon('trash', 'w-4 h-4') ?><?= e(t('حذف')) ?></button><?php endif; ?>
        <button type="button" id="ps-clear" class="ps-b<?= $bmg ? '' : ' ms-auto' ?>" aria-label="<?= e(t('إلغاء التحديد')) ?>" title="<?= e(t('إلغاء التحديد')) ?>"><?= ui_icon('x', 'w-4 h-4') ?></button>
      </div>
      <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-4" id="ps-grid">
        <?php
        $pm = function ($p) use ($metrics) {
            if (isset($metrics[$p['_id']])) return $metrics[$p['_id']];
            foreach ((array)($p['platforms'] ?? []) as $pl) if (!empty($pl['platformPostId']) && isset($metrics[$pl['platformPostId']])) return $metrics[$pl['platformPostId']];
            return null;
        };
        ?>
        <?php if ($part) ob_clean(); $notesMap = ps_notes(array_values(array_filter(array_map(function ($x) { return (string)($x['_id'] ?? ''); }, $posts)))); ?>
        <?php $lastDay = null; $nowv = array_filter((array)json_decode((string)setting('cp_nowv_' . (int)ws('id'), ''), true), function ($t) { return (int)$t > time() - 1800; }); $tzx = new DateTimeZone(site_timezone()); $today = (new DateTime('now', $tzx))->format('Y-m-d');
        foreach ($posts as $p):
            $st = (string)($p['status'] ?? ''); [$label] = status_label($st); if ($st === 'scheduled' && isset($nowv[(string)($p['_id'] ?? '')])) $label = t('قيد المعالجة، يُنشر خلال دقائق');
            $w0 = $p['scheduledFor'] ?? $p['publishedAt'] ?? $p['createdAt'] ?? null; $dk = '';
            if ($w0) { try { $dd = new DateTime((string)$w0); $dd->setTimezone($tzx); $dk = $dd->format('Y-m-d'); } catch (Throwable $e) { $dk = ''; } }
            // التجميع بالأيام بس في التابات المترتبة بالتاريخ
            if (in_array($status, ['scheduled', 'published'], true) && !$sort && $dk !== '' && $dk !== $lastDay) { $lastDay = $dk;
                $diff = (int)round((strtotime($dk) - strtotime($today)) / 86400);
                $dl = [0 => t('النهارده'), 1 => t('بكرة'), -1 => t('امبارح')][$diff] ?? weekday_name((int)date('w', strtotime($dk)));
                echo '<div class="ps-day col-span-full flex items-center gap-2 pt-2 text-xs font-semibold text-ink-500"><span class="' . ($diff === 0 ? 'text-brand-700' : '') . '">' . e($dl) . '</span><span class="text-ink-300 font-normal" dir="ltr">' . e(date('d/m/Y', strtotime($dk))) . '</span><span class="flex-1 h-px bg-ink-200"></span></div>';
            }
            $m = $p['mediaItems'][0] ?? null; $mt = $m['type'] ?? '';
            $when = $p['scheduledFor'] ?? $p['publishedAt'] ?? $p['createdAt'] ?? null;
            $pls = $p['platforms'] ?? []; $accIds = []; $errs = [];
            foreach ($pls as $pl) { $aid = is_array($pl['accountId'] ?? null) ? ($pl['accountId']['_id'] ?? '') : ($pl['accountId'] ?? ''); $accIds[] = $aid; if (($pl['status'] ?? '') === 'failed' && !empty($pl['errorMessage'])) $errs[] = platform_label($pl['platform'] ?? '') . ': ' . $pl['errorMessage']; }
            $cap = trim(preg_replace('/\s+/u', ' ', (string)($p['content'] ?? ''))); $cap = $cap !== '' ? mb_substr($cap, 0, 40) : t('منشور بلا نص، %s', fmt_date($when)); // اسم المنشور لقارئ الشاشة
            $pf = implode(' ', array_unique(array_map(function ($pl) { return (string)($pl['platform'] ?? ''); }, $pls)));
            ?>
          <?php
            $plv = [];
            foreach ($pls as $pl) $plv[] = ['pf' => (string)($pl['platform'] ?? ''), 'st' => (string)($pl['status'] ?? ''), 'url' => (string)($pl['platformPostUrl'] ?? ''), 'err' => (string)($pl['errorMessage'] ?? ''), 'hint' => !empty($pl['errorMessage']) ? ps_fail_hint((string)$pl['errorMessage']) : '',
                'acc' => $accounts[pub_acc_id($pl['accountId'] ?? '')]['name'] ?? '', 'cc' => (string)($pl['customContent'] ?? '')];
            $pdata[$p['_id']] = ['txt' => (string)($p['content'] ?? ''), 'st' => $st, 'stl' => $label, 'at' => (string)$when, 'sched' => (string)($p['scheduledFor'] ?? ''),
                'media' => array_values(array_filter(array_map(function ($m) { return ['t' => (string)($m['type'] ?? ''), 'u' => (string)($m['url'] ?? '')]; }, (array)($p['mediaItems'] ?? [])), function ($m) { return $m['u'] !== ''; })),
                'pl' => $plv, 'pend' => isset(ps_pending()[$p['_id']]) ? 1 : 0, 'own' => ps_allowed($p, true) ? 1 : 0];
          ?>
          <?php $mx = $pm($p); if ($mx) $pdata[$p['_id']]['m'] = $mx; ?>
          <?php $pnotes = $notesMap[$p['_id']] ?? []; $pdata[$p['_id']]['notes'] = $pnotes; ?>
          <?php $ptags = $tagsMap[$p['_id']] ?? []; $pdata[$p['_id']]['tags'] = $ptags; $pdata[$p['_id']]['eg'] = $egMap[$p['_id']] ?? 0; $pdata[$p['_id']]['acc'] = array_values(array_filter($accIds)); ?>
          <article data-tags="<?= e(implode('|', $ptags)) ?>" data-acc="<?= e(implode(' ', array_filter($accIds))) ?>" data-eng="<?= $mx ? (int)$mx['eng'] : -1 ?>" data-imp="<?= $mx ? (int)$mx['imp'] : -1 ?>" data-likes="<?= $mx ? (int)$mx['likes'] : -1 ?>" data-cm="<?= $mx ? (int)$mx['comments'] : -1 ?>" data-rate="<?= $mx && $mx['rate'] !== null ? $mx['rate'] : -1 ?>" data-st="<?= e((string)($p['status'] ?? '')) ?>" data-t="<?= e((string)($when ?? '')) ?>" class="ps-card group relative card p-0 overflow-hidden flex flex-col transition hover:shadow-lg hover:-translate-y-0.5" data-id="<?= e($p['_id']) ?>" data-pf="<?= e($pf) ?>">
            <?php if ($m && !empty($m['url'])): ?>
              <a href="<?= e(url('post_edit', ['id' => $p['_id'], 'ret' => $editRet])) ?>" class="ps-media relative block aspect-[4/3] bg-ink-100 overflow-hidden">
                <?php if ($mt === 'video'): ?><?php $thumb = (string)($m['thumbnail'] ?? $m['thumbnailUrl'] ?? $m['previewUrl'] ?? ''); ?><?php if ($thumb !== ''): ?><img src="<?= e(thumb_url($thumb)) ?>" class="w-full h-full object-contain" loading="lazy" decoding="async" alt="" referrerpolicy="no-referrer"><?php else: ?><span class="w-full h-full block bg-ink-900"></span><?php endif; ?><span class="absolute inset-0 flex items-center justify-center"><span class="w-10 h-10 rounded-full bg-ink-900/60 text-[#fff] flex items-center justify-center"><svg class="ps-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4l13 8-13 8z"/></svg></span></span>
                <?php elseif ($mt === 'document'): ?><span class="w-full h-full flex items-center justify-center text-sm text-ink-500"><?= e(t('ملف')) ?></span>
                <?php else: ?><img src="<?= e(thumb_url((string)$m['url'])) ?>" class="w-full h-full object-contain" loading="lazy" decoding="async" alt="" referrerpolicy="no-referrer"><?php endif; ?>
                <?php if (count($p['mediaItems']) > 1): ?><span class="absolute bottom-2 end-2 rounded-md bg-ink-900/70 text-[#fff] text-[10px] px-1.5 py-0.5">+<?= count($p['mediaItems']) - 1 ?></span><?php endif; ?>
              </a>
            <?php endif; ?>
            <div class="p-4 flex-1 flex flex-col">
              <div class="flex items-center gap-2">
                <label class="shrink-0 cursor-pointer flex"><input type="checkbox" class="ps-sel w-4 h-4 rounded opacity-70 group-hover:opacity-100 checked:opacity-100 focus:opacity-100 transition" aria-label="<?= e(t('تحديد: %s', $cap)) ?>"></label>
                <span class="rounded-md px-1.5 py-0.5 text-[10px] font-medium <?= $stCls[$st] ?? 'bg-ink-100 text-ink-600' ?>"><?= e($label) ?></span><?php if (isset(ps_pending()[$p['_id']])): ?><span class="rounded-md px-1.5 py-0.5 text-[10px] font-medium bg-amber-100 text-amber-800"><?= e(t('ينتظر الموافقة')) ?></span><?php endif; ?>
                <span class="ps-nc text-[10px] rounded-full bg-amber-100 text-amber-800 px-1.5 py-0.5 <?= $pnotes ? '' : 'hidden' ?>" title="<?= e(t('ملاحظات الفريق')) ?>"><svg class="ps-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h9l4 4v14H6zM14 3v5h5M9 13h6M9 17h6"/></svg> <b><?= count($pnotes) ?></b></span>
                <span class="ps-when text-[11px] text-ink-500 tabular-nums" data-at="<?= e((string)$when) ?>" data-st="<?= e($st) ?>" title="<?= e(fmt_date($when)) ?>"><?= e(fmt_date($when)) ?></span>
                <div class="ms-auto flex -space-x-1 rtl:space-x-reverse">
                  <?php foreach ($pls as $pl): $u = $pl['platformPostUrl'] ?? null; $ic = platform_icon((string)($pl['platform'] ?? ''), 'w-[18px] h-[18px]', 'badge'); ?>
                    <?php if ($u): ?><a href="<?= e($u) ?>" target="_blank" rel="noopener" class="rounded-full ring-2 ring-white hover:scale-110 transition" title="<?= e(t('فتح على %s', platform_label((string)($pl['platform'] ?? '')))) ?>"><?= $ic ?></a>
                    <?php else: ?><span class="rounded-full ring-2 ring-white <?= ($pl['status'] ?? '') === 'failed' ? 'opacity-40' : '' ?>" title="<?= e(platform_label((string)($pl['platform'] ?? ''))) ?>"><?= $ic ?></span><?php endif; ?>
                  <?php endforeach; ?>
                </div>
              </div>
              <a href="<?= e(url('post_edit', ['id' => $p['_id'], 'ret' => $editRet])) ?>" data-open="<?= e($p['_id']) ?>" class="ps-open mt-2.5 block flex-1"><p class="ps-txt text-sm text-ink-800 whitespace-pre-line line-clamp-4" dir="auto"><?= ($p['content'] ?? '') !== '' ? e(mb_substr((string)$p['content'], 0, 600)) : '<span class="text-ink-400 italic">' . e(t('(بدون نص)')) . '</span>' ?></p></a>
              <div class="ps-tags mt-2 flex flex-wrap gap-1 <?= $ptags ? '' : 'hidden' ?>"><?php foreach ($ptags as $tg): ?><span class="rounded-full bg-violet-50 text-violet-700 border border-violet-200 text-[10px] px-2 py-0.5">#<?= e($tg) ?></span><?php endforeach; ?></div>
              <?php if ($mx): $nf = function ($n) { return $n >= 999500 ? round($n / 1e6, 1) . 'M' : ($n >= 1000 ? round($n / 1000, $n >= 10000 ? 0 : 1) . 'K' : (string)$n); }; ?>
                <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-ink-500 tabular-nums">
                  <?php if ($mx['eng'] >= $topCut && $mx['eng'] > 0): ?><span class="rounded-md bg-orange-100 text-orange-800 px-1.5 py-0.5 font-medium"><svg class="ps-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21a7 7 0 007-7c0-4-3-6-4-9-1 2-2 3-3 3 0-2-1-4-3-5 0 4-4 6-4 11a7 7 0 007 7zM12 21a3 3 0 003-3c0-2-1.5-3-3-5-1.5 2-3 3-3 5a3 3 0 003 3z"/></svg> <?= e(t('الأعلى تفاعل')) ?></span><?php endif; ?>
                  <?php if ($mx['imp']): ?><span title="<?= e(t('مرات الظهور')) ?>"><svg class="ps-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12zM12 15a3 3 0 100-6 3 3 0 000 6z"/></svg> <?= e($nf($mx['imp'])) ?></span><?php endif; ?>
                  <span title="<?= e(t('إعجاب')) ?>"><svg class="ps-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20s-8-5-8-11a4.5 4.5 0 018-2.8A4.5 4.5 0 0120 9c0 6-8 11-8 11z"/></svg> <?= e($nf($mx['likes'])) ?></span>
                  <span title="<?= e(t('تعليق')) ?>"><svg class="ps-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v11H9l-5 4z"/></svg> <?= e($nf($mx['comments'])) ?></span>
                  <?php if ($mx['shares']): ?><span title="<?= e(t('مشاركة')) ?>"><svg class="ps-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M14 5h5v5M19 5l-8 8M18 14v5H5V6h5"/></svg> <?= e($nf($mx['shares'])) ?></span><?php endif; ?>
                  <?php if ($mx['rate'] !== null): ?><span class="ms-auto font-medium <?= $mx['rate'] >= 3 ? 'text-lime-700' : 'text-ink-600' ?>" title="<?= e(t('نسبة التفاعل')) ?>"><?= e(t('التفاعل')) ?> <bdi dir="ltr"><?= e((string)$mx['rate']) ?>%</bdi></span><?php endif; ?>
                </div>
              <?php endif; ?>
              <?php if ($errs): ?><details class="mt-2 rounded-xl bg-red-50 border border-red-200 px-3 py-2"><summary class="cursor-pointer text-[11px] font-medium text-red-700"><?= e(t('سبب الفشل')) ?></summary><?php foreach ($errs as $er): ?><p class="text-[11px] text-red-700 mt-1 break-words"><?= e(mb_substr($er, 0, 300)) ?></p><?php endforeach; ?></details><?php endif; ?>
              <div class="flex items-center gap-1 mt-3 pt-3 border-t border-ink-100 text-xs">
                <a href="<?= e(url('post_edit', ['id' => $p['_id'], 'ret' => $editRet])) ?>" class="rounded-lg px-2 py-1 text-brand-700 hover:bg-brand-50 font-medium"><svg class="ps-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16zM13.5 6.5l4 4"/></svg> <?= e(t('تعديل')) ?></a>
                <?php if (in_array($st, ['failed', 'partial'], true) && can('posts.manage') && ps_allowed($p, true)): ?><button type="button" class="ps-retry rounded-lg px-2 py-1 text-red-700 bg-red-50 hover:bg-red-100 font-medium"><svg class="ps-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11a8 8 0 00-14.9-4M4 4v4h4M4 13a8 8 0 0014.9 4M20 20v-4h-4"/></svg> <?= e(t('أعد المحاولة')) ?></button><?php endif; ?>
                <?php foreach ($pls as $pl) { $bu = ($pl['status'] ?? '') === 'published' ? ads_boost_url((string)($pl['platform'] ?? ''), (string)(is_array($pl['accountId'] ?? null) ? ($pl['accountId']['_id'] ?? '') : ($pl['accountId'] ?? '')), (string)($pl['platformPostId'] ?? '')) : null; if ($bu) { ?><a href="<?= e($bu) ?>" class="rounded-lg px-2 py-1 text-amber-800 hover:bg-amber-50 font-medium inline-flex items-center gap-1" title="<?= e(t('روّجه كإعلان على %s', platform_label((string)$pl['platform']))) ?>"><?= ui_icon('zap', 'w-3.5 h-3.5') ?><?= e(t('روّج')) ?></a><?php break; } } ?>
                <?php if ($mk): ?><a href="<?= e(url('compose', ['dup_text' => mb_substr((string)($p['content'] ?? ''), 0, 1500), 'dup_acc' => implode(',', array_filter($accIds))])) ?>" data-dupl="<?= e($p['_id']) ?>" class="w-8 h-8 grid place-items-center rounded-lg text-ink-500 hover:bg-ink-100 hover:text-ink-900" title="<?= e(t('منشور جديد بالنص والحسابات نفسها، دون الوسائط')) ?>" aria-label="<?= e(t('تكرار: %s', $cap)) ?>"><svg class="ps-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l9 5-9 5-9-5zM3 13l9 5 9-5M3 17l9 5 9-5"/></svg></a><?php endif; ?>
                <button type="button" class="ps-copy w-8 h-8 grid place-items-center rounded-lg text-ink-500 hover:bg-ink-100 hover:text-ink-900" title="<?= e(t('نسخ النص')) ?>" aria-label="<?= e(t('نسخ النص: %s', $cap)) ?>"><svg class="ps-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 8h11v12H8zM5 16V4h11"/></svg></button>
                <?php if ($st !== 'publishing' && can('posts.manage') && !isset(ps_pending()[$p['_id']]) && ps_allowed($p, true)): ?><button type="button" class="ps-del ms-auto w-8 h-8 grid place-items-center rounded-lg text-ink-400 hover:bg-red-50 hover:text-red-600" title="<?= e(t('حذف')) ?>" aria-label="<?= e(t('حذف: %s', $cap)) ?>"><svg class="ps-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v6M14 11v6"/></svg></button><?php endif; ?>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
        <?php if ($part) {
            $html = preg_replace('/>\s+</', '> <', trim((string)ob_get_clean()));
            header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
            $out = json_encode(['html' => $html, 'posts' => $pdata ?: new stdClass(), 'icons' => array_combine(array_keys($plats) ?: [], array_map(function ($p) { return platform_icon($p, 'w-3 h-3'); }, array_keys($plats))) ?: new stdClass(), 'plab' => array_combine(array_keys($plats) ?: [], array_map('platform_label', array_keys($plats))) ?: new stdClass()], JSON_UNESCAPED_UNICODE);
            if (strpos((string)($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''), 'gzip') !== false && function_exists('gzencode') && !ini_get('zlib.output_compression')) { header('Content-Encoding: gzip'); header('Vary: Accept-Encoding'); $out = gzencode($out, 5); }
            exit($out);
        } ?>
      </div>
      <div id="ps-empty" class="hidden card p-8 text-center text-sm text-ink-500"><p><?= e(t('لا توجد نتائج.')) ?></p><button type="button" id="ps-clrq" class="btn-ghost mt-3"><?= e(t('امسح البحث والفلاتر')) ?></button></div>
      <dialog id="ps-rep" class="wsx-dlg" data-own-guard aria-labelledby="ps-rep-h"><form class="p-6 space-y-4" method="dialog" data-no-ajax novalidate>
        <h2 id="ps-rep-h" class="font-bold text-lg text-ink-900"><?= e(t('ابحث واستبدل في المنشورات المحددة')) ?></h2>
        <p class="text-sm text-ink-600"><?= e(t('يشمل المجدول والمسودات والفاشل، والنصوص الخاصة بكل منصة.')) ?></p>
        <label class="block"><span class="label"><?= e(t('النص الحالي')) ?></span><input id="ps-rep-f" class="input" dir="auto" autocomplete="off"></label>
        <label class="block"><span class="label"><?= e(t('النص البديل')) ?></span><input id="ps-rep-r" class="input" dir="auto" autocomplete="off"></label>
        <label class="flex items-center gap-2 text-sm text-ink-700 min-h-[2rem] cursor-pointer"><input type="checkbox" id="ps-rep-cs" class="w-4 h-4"> <?= e(t('مطابقة حالة الأحرف الإنجليزية')) ?></label>
        <p id="ps-rep-info" class="text-sm text-ink-600" role="status"></p>
        <div class="flex gap-2 justify-end pt-1"><button type="button" class="btn-ghost" data-close><?= e(t('إلغاء')) ?></button><button type="submit" id="ps-rep-go" class="btn-primary"><?= e(t('استبدال')) ?></button></div>
      </form></dialog>
      <div id="ps-dr" class="fixed inset-0 z-[60] hidden" aria-hidden="true">
        <div class="absolute inset-0 bg-ink-900/40" data-close></div>
        <div class="absolute top-0 bottom-0 end-0 w-full sm:w-[480px] bg-white shadow-2xl flex flex-col" role="dialog" aria-modal="true" aria-labelledby="ps-dr-h">
          <div class="flex items-center gap-2 p-4 border-b border-ink-100">
            <h3 id="ps-dr-h" class="font-semibold text-ink-900 flex-1"><?= e(t('تفاصيل المنشور')) ?></h3>
            <button type="button" id="ps-dr-prev" class="btn-ghost !px-2 !py-1 text-xs" aria-label="<?= e(t('المنشور السابق')) ?>"><?= is_rtl() ? '→' : '←' ?></button>
            <button type="button" id="ps-dr-next" class="btn-ghost !px-2 !py-1 text-xs" aria-label="<?= e(t('المنشور التالي')) ?>"><?= is_rtl() ? '←' : '→' ?></button>
            <button type="button" class="btn-ghost !px-2 !py-1" data-close aria-label="<?= e(t('اقفل')) ?>">✕</button>
          </div>
          <div id="ps-dr-body" class="flex-1 overflow-y-auto p-4 space-y-4"></div>
          <div id="ps-dr-acts" class="p-3 border-t border-ink-100 flex flex-wrap items-center gap-2"></div>
        </div>
      </div>
      <?php if ($pageNo < $pages): ?>
        <div class="text-center mt-6"><button type="button" id="ps-loadmore" data-next="<?= e(url('posts', array_filter(['view' => 'list', 'status' => $status, 'sort' => $sort, 'n' => $pageNo + 1, 'q' => $q, 'queue' => $qf, 'deep' => $deep ? 1 : '']))) ?>" data-pages="<?= (int)$pages ?>" data-page="<?= (int)$pageNo ?>" class="btn-ghost"><?= e(t('عرض المزيد')) ?> <span class="text-ink-400 text-xs"><?= e(t('(صفحة %s من %s)', $pageNo + 1, $pages)) ?></span></button></div>
      <?php endif; ?>
      <?php if ($pages > 1): ?>
        <div class="ps-pager flex items-center justify-center gap-1 mt-6">
          <?php if ($pageNo > 1): ?><a class="tb px-3 text-sm" href="<?= e(url('posts', array_filter(['view' => 'list', 'status' => $status, 'sort' => $sort, 'n' => $pageNo - 1, 'q' => $q, 'queue' => $qf, 'deep' => $deep ? 1 : '']))) ?>">‹ <?= e(t('السابق')) ?></a><?php endif; ?>
          <?php for ($i = max(1, $pageNo - 2); $i <= min($pages, $pageNo + 2); $i++): ?><a class="tb w-9 justify-center text-sm <?= $i === $pageNo ? '!bg-brand-600 !text-[#fff]' : '' ?>" href="<?= e(url('posts', array_filter(['view' => 'list', 'status' => $status, 'sort' => $sort, 'n' => $i, 'q' => $q, 'queue' => $qf, 'deep' => $deep ? 1 : '']))) ?>"><?= $i ?></a><?php endfor; ?>
          <?php if ($pageNo < $pages): ?><a class="tb px-3 text-sm" href="<?= e(url('posts', array_filter(['view' => 'list', 'status' => $status, 'sort' => $sort, 'n' => $pageNo + 1, 'q' => $q, 'queue' => $qf, 'deep' => $deep ? 1 : '']))) ?>"><?= e(t('التالي')) ?> ›</a><?php endif; ?>
        </div>
      <?php endif; ?>

    <?php else: // التقويم
        foreach ($posts as $p) { $it = ps_cal_item($p); if ($it) $data[] = $it; }
        ?>
      <div class="card p-0 overflow-hidden" id="ps-cal">
        <div class="flex flex-wrap items-center gap-2 px-4 py-2 min-h-14 border-b border-ink-200">
          <button type="button" data-cal="prev" class="tb w-9 justify-center" aria-label="<?= e(t('الشهر السابق')) ?>"><svg class="w-4 h-4 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><path d="M15 18l-6-6 6-6"/></svg></button>
          <b class="text-base text-ink-900 min-w-[10rem] text-center" id="cal-title"></b>
          <button type="button" data-cal="next" class="tb w-9 justify-center" aria-label="<?= e(t('الشهر التالي')) ?>"><svg class="w-4 h-4 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><path d="M9 6l6 6-6 6"/></svg></button>
          <button type="button" data-cal="today" class="tb px-3 text-xs"><?= e(t('النهارده')) ?></button>
          <span class="tb p-0.5 gap-0.5" id="cal-jump" title="<?= e(t('انتقل إلى شهر')) ?>"><select id="cal-jm" class="cal-js" aria-label="<?= e(t('الشهر')) ?>"></select><select id="cal-jy" class="cal-js" aria-label="<?= e(t('السنة')) ?>"></select></span>
          <div class="tb p-0.5 gap-0.5" role="group" aria-label="<?= e(t('طريقة العرض')) ?>">
            <button type="button" data-calv="month" class="cal-v h-8 px-2.5 rounded-lg text-xs"><?= e(t('شهر')) ?></button>
            <button type="button" data-calv="week" class="cal-v h-8 px-2.5 rounded-lg text-xs"><?= e(t('أسبوع')) ?></button>
          </div>
          <select id="cal-acc" aria-label="<?= e(t('الحساب')) ?>" class="input !mt-0 !h-8 !py-0 !w-auto text-xs"><option value=""><?= e(t('كل الحسابات')) ?></option><?php foreach (($accounts ?? []) as $aid => $a): ?><option value="<?= e($aid) ?>"><?= e($a['name']) ?><?= $a['plat'] ? ' · ' . e(platform_label($a['plat'])) : '' ?></option><?php endforeach; ?></select>
          <?php if (can('posts.manage')): ?>
          <details class="relative hidden" id="cal-tools"><!-- أدواته بتتنقل لقايمة «أدوات» اللي فوق (posts.js) --><summary class="tb px-3 text-xs list-none cursor-pointer"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 15a3 3 0 100-6 3 3 0 000 6zM19 12a7 7 0 00-.1-1.2l2-1.5-2-3.4-2.3.9a7 7 0 00-2-1.2L14 3h-4l-.6 2.6a7 7 0 00-2 1.2l-2.3-.9-2 3.4 2 1.5A7 7 0 005 12c0 .4 0 .8.1 1.2l-2 1.5 2 3.4 2.3-.9a7 7 0 002 1.2L10 21h4l.6-2.6a7 7 0 002-1.2l2.3.9 2-3.4-2-1.5c.1-.4.1-.8.1-1.2z"/></svg> <?= e(t('أدوات')) ?></summary>
            <div class="absolute start-0 mt-1 z-40 w-52 rounded-xl border border-ink-200 bg-white shadow-lg p-1 flex flex-col text-sm">
              <button type="button" data-ct="gaps" class="text-start px-3 py-2 rounded-lg hover:bg-ink-50"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h6v6H4zM14 14h6v6h-6zM10 7h4a3 3 0 013 3v4M7 10v4a3 3 0 003 3h4"/></svg> <?= e(t('املا الفراغات')) ?></button>
              <button type="button" data-ct="copyw" class="text-start px-3 py-2 rounded-lg hover:bg-ink-50"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 8h11v12H8zM5 16V4h11"/></svg> <?= e(t('انسخ الأسبوع للجاي')) ?></button>
              <button type="button" data-ct="pause" class="text-start px-3 py-2 rounded-lg hover:bg-ink-50"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14M16 5v14"/></svg> <?= e(t('أجّل فترة')) ?></button>
              <?php if (can('posts.manage')): ?><button type="button" data-ct="goals" class="text-start px-3 py-2 rounded-lg hover:bg-ink-50"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21a9 9 0 100-18 9 9 0 000 18zM12 17a5 5 0 100-10 5 5 0 000 10zM12 13a1 1 0 100-2 1 1 0 000 2z"/></svg> <?= e(t('أهداف أسبوعية')) ?></button><?php endif; ?>
              <button type="button" data-ct="busy" class="text-start px-3 py-2 rounded-lg hover:bg-ink-50"><?= ui_icon('alert', 'w-4 h-4 inline-block align-[-3px] shrink-0') ?> <?= e(t('حد الازدحام اليومي')) ?></button>
              <button type="button" data-ct="black" class="text-start px-3 py-2 rounded-lg hover:bg-ink-50"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21a9 9 0 100-18 9 9 0 000 18zM5.6 5.6l12.8 12.8"/></svg> <?= e(t('أوقات ممنوعة')) ?></button>
            </div></details>
          <?php endif; ?>
          <div class="cal-lg ms-auto flex flex-wrap gap-3 text-[11px] text-ink-500">
            <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-brand-500"></span><?= e(t('مجدول')) ?></span>
            <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-lime-500"></span><?= e(t('تم النشر')) ?></span>
            <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-red-500"></span><?= e(t('فشل')) ?></span>
            <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-ink-400"></span><?= e(t('مسودات')) ?></span>
          </div>
        </div>
        <div id="cal-seasons" class="hidden flex flex-wrap items-center gap-2 px-4 py-2 border-b border-ink-100 text-xs"></div>
        <p id="cal-part" class="hidden px-4 py-2 border-b border-ink-100 text-xs text-ink-500" role="status"><span id="cal-part-t"><?= e(t('هذه الفترة قديمة، وقد لا تظهر كل منشوراتها المنشورة.')) ?></span> <button type="button" id="cal-part-b" class="link hidden min-h-[1.75rem]"><?= e(t('اجلب الأقدم')) ?></button></p>
        <div id="cal-health" class="hidden flex flex-wrap items-center gap-2 px-4 py-2 border-b border-ink-100 text-xs"></div>
        <div class="grid grid-cols-7 border-b border-ink-100 bg-ink-50 text-[11px] font-medium text-ink-500" id="cal-dow"></div>
        <div class="grid grid-cols-7" id="cal-grid"></div>
        <div id="cal-week" class="hidden overflow-y-auto max-h-[38rem]" dir="ltr"></div>
      </div>
      <dialog id="cal-dups" class="cal-side" data-own-guard aria-labelledby="cal-dups-h"><div class="cal-side-in">
        <div class="flex items-center gap-2 p-4 border-b border-ink-100"><h2 id="cal-dups-h" class="font-semibold text-ink-900 flex-1"><?= e(t('منشورات بالنص نفسه')) ?></h2><button type="button" class="btn-ghost !px-2 !py-1 min-w-[2.25rem] min-h-[2.25rem]" data-close aria-label="<?= e(t('اقفل')) ?>">✕</button></div>
        <p id="cal-dups-p" class="px-4 pt-3 text-xs text-ink-500"><?= e(t('المنصات (زي لينكدإن وX) ممكن ترفض أو تقلل وصول المنشور المكرر. خلّي كل نسخة بصياغة مختلفة.')) ?></p>
        <div id="cal-dups-body" class="flex-1 overflow-y-auto p-4 space-y-4"></div>
      </div></dialog>
      <p class="text-[11px] text-ink-400 mt-2"><?= e(t('التقويم بيجيب كل المنشورات المجدولة في الفترة اللي قدامك، ولما تقلّب بيجيب الباقي. اضغط على يوم فاضي في المستقبل عشان تعمل منشور فيه.')) ?><?php if (can('posts.manage')): ?> <span class="hidden sm:inline"><?= e(t('اسحب أي منشور مجدول إلى يوم آخر لتغيير موعده (بالساعة نفسها).')) ?></span><?php endif; ?></p>
    <?php endif; ?>
    <?php endif; ?>
    <?php $diagRows = isset($_GET['diag']) ? (array)json_decode((string)setting('ps_diag_' . (int)ws('id'), '[]'), true) : []; if ($diagRows && can('posts.manage')): // تشخيص للدعم بس (?diag=1) ?>
      <?php if (is_admin()): ?><details class="card p-4 mt-6 text-sm" id="ps-diag">
        <summary class="cursor-pointer font-semibold text-ink-800"><?= ui_icon('search', 'w-4 h-4 inline-block align-[-3px]') ?> <?= e(t('تشخيص تغيير المواعيد')) ?> <span class="text-xs text-ink-500 font-normal">(<?= e(t('آخر %s محاولة', count($diagRows))) ?>: <?= e(t('%s نجحت', count(array_filter($diagRows, function ($d) { return !empty($d['ok']); })))) ?>)</span></summary>
        <p class="text-xs text-ink-500 mt-2"><?= e(t('لو تغيير الميعاد مش بيتحفظ، انسخ اللي تحت وابعته للدعم. مفيهوش مفاتيح ولا بيانات سرية.')) ?></p>
        <textarea readonly id="ps-diag-txt" class="input font-mono text-[11px] mt-2" rows="8" dir="ltr"><?= e(json_encode($diagRows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></textarea>
        <button type="button" class="btn-ghost !text-xs mt-2" data-ux="copy" data-ux-to="#ps-diag-txt"><?= e(t('انسخ')) ?></button>
      </details><?php endif; ?>
    <?php endif; ?>
    <?php
      $tzc2 = new DateTimeZone(site_timezone());
      $calRange = $view === 'cal' ? [(new DateTime('first day of this month', $tzc2))->modify('-7 day')->format('Y-m-d'), (new DateTime('last day of next month', $tzc2))->modify('+7 day')->format('Y-m-d')] : null;
      if ($view === 'cal' && getenv('UI_FIXTURES')) $calRange = ['2000-01-01', '2000-01-01']; // اختبار: نجبر التحميل بالفترات
    ?>
    <script<?= csp_nz() ?>>window.PSX = <?= json_encode(['cntLive' => $z && !$apiError ? url('posts', ['ajax' => 'counts']) : '', 'cntUrl' => !$counts && $z && !$apiError ? url('posts', ['ajax' => 'counts']) : '', 'calPref' => json_decode((string)setting('ps_calpref_' . (int)ws('id') . '_' . (int)(current_user()['id'] ?? 0), ''), true) ?: null, 'calRange' => $calRange, 'calUrl' => url('posts', array_filter(['ajax' => 'cal', 'status' => $status])), 'calPartial' => $calPartial, 'view' => $view, 'weekStart' => in_array('sun', (array)cx('weekend'), true) ? 1 : 6, 'data' => $data, 'tz' => site_timezone(), 'icons' => array_combine(array_keys($plats) ?: [], array_map(function ($p) { return platform_icon($p, 'w-3 h-3'); }, array_keys($plats))) ?: new stdClass(),
      'compose' => $mk ? url('compose') : '', 'more' => $pageNo < $pages || $pageNo > 1, 'deep' => $deep, 'edit' => url('post_edit', ['id' => '__ID__', 'ret' => $editRet]), 'canDel' => can('posts.manage'), 'canDup' => can('posts.create'), 'url' => url('posts'), 'csrf' => csrf_token(), 'calToolsLbl' => t('أدوات التقويم'),
      'posts' => $pdata ?: new stdClass(), 'plab' => array_combine(array_keys($plats) ?: [], array_map('platform_label', array_keys($plats))) ?: new stdClass(),
      'hid' => t('(ومحدد مخفي: %s)'), 'dupAsk' => t('ينتقل النص والحسابات فقط، دون الصور والفيديو. لنسخة كاملة استخدم «نسخة كمسودة». هل تريد المتابعة؟'), 'blackT' => t('مواعيد وقعت في وقت ممنوع: %s. نُفّذ طلبك، ويمكنك تغيير الموعد.'), 'keptT' => t('منشورات فيها نص خاص بحساب لم يتغير: %s'), 'custL' => t('لهذه الحسابات نص خاص يُنشر بدل هذا النص:'), 'custC' => t('استخدم النص الجديد لها أيضًا'), 'pendL' => t('هذه المسودة تنتظر موافقة المدير. وافق عليها أو ارفضها من صفحة «الموافقات».'), 'partDone' => t('توقفت العملية قبل اكتمالها'),
      'q' => ['canEg' => can('posts.manage'), 'open' => t('افتح على المنصة'), 'edit' => t('تعديل كامل'), 'retry' => t('أعد المحاولة'), 'dup' => t('نسخة كمسودة'), 'del' => t('حذف'), 'resched' => t('غيّر الميعاد'), 'save' => t('احفظ'), 'editT' => t('عدّل النص'), 'moved' => t('اتنقل لـ %s'), 'moving' => t('بننقله…'), 'pastDay' => t('مينفعش تنقله ليوم فات'),
        'csvH' => ['id', 'status', 'time', 'platforms', 'text', 'links', 'errors', 'impressions', 'likes', 'comments', 'shares', 'engagement_rate'],
        'mImp' => t('مرات الظهور'), 'mLikes' => t('إعجاب'), 'mCom' => t('تعليق'), 'mSh' => t('مشاركة'), 'mRate' => t('نسبة التفاعل'), 'perf' => t('الأداء'),
        'openP' => $openP, 'ppl' => can('posts.create') ? array_column(pn_people(), 1) : [], 'nmT' => t('أُبلغ من ذكرتهم في الملاحظة.'), 'vT' => t('نسخ النص السابقة'), 'vNone' => t('لا نسخ سابقة. نحفظ النص القديم عند كل تعديل يتم من هنا.'), 'vBy' => t('قبل تعديل %s'), 'vBack' => t('ضعه في خانة التعديل'), 'vPut' => t('وُضع النص القديم في خانة التعديل. راجعه ثم احفظ.'), 'pvT' => t('معاينة للعميل'), 'pvH' => t('رابط يعرض المنشور كما هو الآن دون حساب. من معه الرابط يراه حتى تنتهي مدته أو تلغيه.'), 'pvGo' => t('أنشئ رابطًا'), 'pvExt' => t('قد يبقى الفيديو أو الملف متاحًا لمن فتحه بعد إلغاء الرابط.'), 'pvD' => t('صالح لمدة'), 'pvDs' => [3 => act_days(3), 7 => act_days(7), 14 => act_days(14), 30 => act_days(30)], 'pvCopy' => t('نسخ الرابط'), 'pvCopied' => t('نُسخ الرابط'), 'pvOnce' => t('انسخ الرابط الآن. لن يظهر مرة أخرى.'), 'pvExp' => t('ينتهي %s'), 'pvN' => t('مرات الفتح: %s'), 'pvOld' => t('تغيّر المنشور بعد هذه النسخة.'), 'pvUp' => t('حدّث النسخة'), 'pvUpd' => t('حُدّثت النسخة. الرابط نفسه يعرض المنشور كما هو الآن.'), 'pvAt' => t('نسخة %s'), 'pvRv' => t('إلغاء الرابط'), 'pvRvQ' => t('إلغاء هذا الرابط؟ لن يفتح لدى من أرسلته إليه.'), 'notesL' => t('ملاحظات الفريق'), 'notePh' => t('ملاحظة داخلية للفريق (لن تُنشر)…'), 'noteAdd' => t('ضيف'), 'canNote' => ps_notes_ok() && can('posts.create'),
        'repost' => t('انشره مرة أخرى'), 'egT' => t('إعادة نشر تلقائية بصياغة جديدة (7 أيام على الأقل)'), 'rpGo' => t('جدولة نسخة'), 'egEvery' => t('كل كام يوم'), 'egOn2' => t('شغّل'), 'egOff' => t('وقّف'), 'egSaved' => t('اتحفظ ✓'), 'repostAt' => t('في ميعاد'), 'reposted' => t('النسخ التي جُدولت: %s'), 'rpQ' => t('عدد النسخ التي ستُجدول من المنشورات المحددة: %s. الأولى في %s، والفاصل بين النسخ بالأيام: %s. هل تريد المتابعة؟'), 'pickT' => t('اختار ميعاد'),
        'tagsL' => t('التاجات'), 'tagsPh' => t('مثلاً: رمضان، عروض، فرع الرياض'), 'tagged' => t('اتحط التاج على %s منشور'), 'tagSaved' => t('اتحفظت التاجات'), 'canTag' => function_exists('an_tags_available') && an_tags_available() && can('posts.create'),
        'saveV' => t('حفظ'), 'dupT' => t('منشورات بالنص نفسه'), 'navL' => ['month' => [t('الشهر السابق'), t('الشهر التالي')], 'week' => [t('الأسبوع السابق'), t('الأسبوع التالي')]], 'egMin' => t('أقل مدة بين مرتين 7 أيام. اكتب 7 أو أكثر.'), 'copyL' => t('جدولة نسخة أخرى'), 'noImg' => t('تعذّر تحميل الصورة'),
        'partT' => t('وصلنا إلى المنشورات التي أُنشئت منذ %s، وما قبلها قد لا يظهر هنا.'), 'dayN' => t('المنشورات: %s'), 'mFull' => t('عرض الشهر كاملًا'), 'mWeek' => t('عرض أسبوع واحد'), 'tFrom' => t('من الساعة'), 'tTo' => t('إلى الساعة'), 'rmRule' => t('حذف القاعدة'),
        'loading' => t('بنحمّل…'), 'pageOf' => t('(صفحة %s من %s)'), 'keysExtra' => [['j / k', t('المنشور التالي / السابق')], ['Enter', t('افتح المنشور')], ['x', t('حدّد المنشور')]],
        'repInfo' => t('المنشورات التي فيها النص: %s من %s محددة. ما نُشر لن يتغير.'), 'repNone' => t('لا يوجد هذا النص في المنشورات المحددة.'), 'repQ' => t('استبدال في %s منشور؟'), 'replaced' => t('عُدّلت منشورات: %s'),
        'weekOf' => t('أسبوع %s'), 'calV' => ['month' => t('شهر'), 'week' => t('أسبوع')],
        'calLoading' => t('جارٍ جلب منشورات هذه الفترة…'),
        'bzT' => t('حد الازدحام اليومي'), 'bzHint' => t('يُعدّ اليوم مزدحمًا إذا زادت منشورات حساب واحد فيه على هذا العدد.'), 'bzSave' => t('حفظ'), 'failT' => t('منشورات لم تُنفَّذ عليها العملية'), 'close' => t('إغلاق'),
        'calFail' => t('تعذّر جلب منشورات هذه الفترة. اضغط لإعادة المحاولة.'),
        'sIn' => t('بعد %s'), 'cwDup' => t('نُسخ هذا الأسبوع من قبل؛ لا يوجد ما يُنسخ.'), 'mvAsk' => t('نقل المنشور إلى %s؟'), 'less' => t('طيّ'),
        'pT' => t('تأجيل منشورات فترة'), 'pFromL' => t('من يوم'), 'pToL' => t('إلى يوم'), 'pDaysL' => t('عدد أيام التأجيل'), 'pCount' => t('المنشورات المجدولة في هذه الفترة: %s'), 'pGo' => t('أجّل المنشورات'), 'cancel' => t('إلغاء'),
        'gT2' => t('جدولة المسودات في الأيام الخالية'), 'gHint2' => t('عدّل أي موعد أو أزل العلامة عمّا لا تريد جدولته.'), 'gGo' => t('جدول المحدد'), 'prog' => t('جارٍ التنفيذ %s'),
        'evEdit' => t('فتح صفحة التعديل'), 'evMove' => t('تغيير الموعد'), 'evSave' => t('حفظ الموعد'), 'noDay' => t('لا توجد منشورات في هذا اليوم.'), 'addDay' => t('منشور جديد في هذا اليوم'), 'today' => t('اليوم'),
        'stL' => ['scheduled' => t('مجدول'), 'published' => t('تم النشر'), 'failed' => t('فشل'), 'partial' => t('نُشر جزئيًّا'), 'draft' => t('مسودة')],
        'seasons' => $view === 'cal' && function_exists('ps_seasons') ? ps_seasons(date('Y-m-d', strtotime('-40 days')), date('Y-m-d', strtotime('+400 days'))) : [], 'compose' => $mk ? url('compose') : '',
'noKb' => t('الأفكار هتبقى أدق لو ملّيت قاعدة المعرفة (خدماتك وأسعارك وجمهورك).'), 'mkPost' => t('اعمل منشور'), 'ideasT' => t('أفكار الأسبوع'), 'thinking' => t('بنفكّر…'),
        'blackout' => json_decode((string)setting('ps_blackout_' . (int)ws('id'), '[]'), true) ?: [], 'canManage' => can('posts.manage'), 'bulkUrl' => can('posts.create') ? url('bulk', ['drop' => 1]) : '',
        'goals' => function_exists('post_goals') ? (object)post_goals() : (object)[], 'gT' => t('أهداف النشر الأسبوعية'), 'gHint' => t('كام منشور في الأسبوع (من السبت للجمعة) لكل حساب. بنعدّ المنشور والمجدول.'), 'gLbl' => t('🎯 هذا الأسبوع'), 'gSaved' => t('اتحفظت الأهداف ✓'),
        'accs' => array_map(function ($a) { return $a['name'] . ($a['plat'] ? ' · ' . platform_label($a['plat']) : ''); }, $accounts ?? []),
        'tPause' => t('أجّل فترة'), 'tCopyW' => t('انسخ الأسبوع للجاي'), 'tGaps' => t('املا الفراغات'), 'tBlack' => t('أوقات ممنوعة'), 'tAllAcc' => t('كل الحسابات'),
        'pFrom' => t('من يوم (YYYY-MM-DD):'), 'pTo' => t('لحد يوم (YYYY-MM-DD):'), 'pDays' => t('أجّلهم كام يوم؟'), 'pDone' => t('اتأجل %s منشور، وفشل %s'), 'pNone' => t('لا توجد منشورات مجدولة في هذه الفترة.'),
        'cwQ' => t('هيتعمل نسخة من %s منشور في الأسبوع ده للأسبوع الجاي في نفس المواعيد. تكمل؟'), 'cwDone' => t('اتنسخ %s منشور للأسبوع الجاي ✓'), 'cwNone' => t('لا توجد منشورات مجدولة هذا الأسبوع.'),
        'gNone' => t('مفيش مسودات تتجدول، أو مفيش أيام فاضية في الأسبوعين الجايين.'), 'gQ' => t('هتتجدول %s مسودة في الأيام الفاضية:'), 'gDone' => t('جُدولت %s مسودة ✓'), 'gHour' => (int)($view === 'cal' && function_exists('best_slots_local') && $z ? ((best_slots_local($z, 1)[0]['hour'] ?? 11)) : 11),
        'bT' => t('أوقات ممنوعة للنشر'), 'bHint' => t('مثلاً صلاة الجمعة أو بعد نص الليل. صفحة الإنشاء بتنبهك لو اخترت وقت منهم، و"املا الفراغات" بيتجنبها.'), 'bAdd' => t('+ قاعدة'), 'bSaved' => t('اتحفظت ✓'), 'bWarn' => t('هذا الوقت من الأوقات الممنوع فيها النشر'),
        'dows' => [t('الأحد'), t('الاتنين'), t('التلات'), t('الأربع'), t('الخميس'), t('الجمعة'), t('السبت')], 'dropT' => t('سيب ملف Excel/CSV هنا عشان يترفع جماعي'), 'egOn' => t('يُعاد كل %s يوم'),
        'sPrep' => t('حضّر منشور'), 'sSoon' => t('مواسم جاية'), 'sApprox' => t('التاريخ تقريبي'), 'ideas' => t('أفكار الأسبوع'),
        'hDup' => t('منشورات بنص متكرر: %s (المجموعات: %s)'), 'hBusy' => t('أيام مزدحمة: %s (تجاوز حساب واحد حد %s يوميًّا)'), 'hLimit' => t('حد الازدحام لكل حساب في اليوم'), 'hOk' => t('الجدول سليم: لا نصوص مكررة ولا أيام مزدحمة'), 'hShow' => t('اعرضهم'), 'hTitle' => t('صحة الجدول'),
        'gN' => t('%s نسخة'), 'vary' => t('اكتبها بصياغات مختلفة'), 'fast' => t('صياغات سريعة'), 'fastT' => t('بالقواعد من غير ذكاء اصطناعي ولا كريديت: بنغير الافتتاحية وترتيب السطور والختام'), 'varying' => t('بنكتب…'), 'applyV' => t('طبّق الصياغات'), 'varied' => t('اتغيّرت صياغة %s منشور'), 'canAi' => can('ai.use'), 'canIdeas' => can('ai.use') && $mk, 'busyN' => 6,
        'varyNote' => t('راجع كل صياغة وعدّلها لو عاوز. مفيش حاجة هتتغير غير لما تدوس "طبّق".'), 'vurl' => url('posts'),
        'gaps' => t('%s بلا منشورات في الأسبوعين القادمين'), 'noGaps' => t('كل الأيام الجاية فيها منشورات ✓'), 'gapDay' => t('فاضي'),
        'done' => t('تم ✓'), 'some' => t('%s تم · %s فشل'), 'retried' => t('اتعملت إعادة محاولة. الحالة هتتحدّث بعد شوية.'), 'duped' => t('اتعمل %s نسخة كمسودة.'), 'shifted' => t('اتأجّل %s منشور.'),
        'noSel' => t('حدد منشورات الأول'), 'shiftQ' => t('تأجيل %s منشور بـ %s؟ (المنشورات اللي مش مجدولة هتتجاهل)'), 'retryQ' => t('إعادة محاولة نشر %s منشور؟'), 'whenL' => t('الميعاد'), 'pfL' => t('المنصات'), 'reason' => t('السبب'), 'media' => t('الوسائط'), 'reload' => t('بنحدّث الصفحة…'),
        'st' => ['published' => t('نُشر'), 'failed' => t('فشل'), 'scheduled' => t('مجدول'), 'pending' => t('مستني'), 'publishing' => t('قيد النشر')]],
      'past' => t('من %s'), 'future' => t('بعد %s'), 'min' => t('%s دقيقة'), 'hr' => t('%s ساعة'), 'day' => t('%s يوم'), 'now' => t('الآن'),
      'back' => t('عاد إلى خطته مسودة: %s.'), 'del' => t('حذف هذا المنشور نهائيًّا؟ لا يمكن التراجع عن الحذف.'), 'delN' => t('حذف المنشورات المحددة (%s) نهائيًّا؟ لا يمكن التراجع عن الحذف.'), 'deleted' => t('تم حذف المنشور.'), 'copied' => t('اتنسخ'), 'err' => t('حصلت مشكلة في الاتصال. جرب تاني.'),
      'purge' => ['bad' => t('اكتب الكلمة المطلوبة كما هي للتأكيد.'), 'ok' => t('حذف كل المجدول'), 'cancel' => t('إلغاء'), 'q' => t('هيتمسح كل المنشورات المجدولة نهائيًا ومش هتقدر ترجعهم. اكتب "احذف" عشان تأكد:'), 'word' => t('احذف'), 'run' => t('بنمسح… اتمسح %s لحد دلوقتي'), 'done' => t('حُذفت المنشورات المجدولة، وعددها: %s'), 'none' => t('مفيش منشورات مجدولة تتمسح.'), 'rl' => t('الخدمة مزدحمة قليلًا، نكمل تلقائيًا…'), 'stop' => t('إيقاف'), 'stopped' => t('توقف الحذف. حُذف حتى الآن: %s'), 'busy' => t('الخدمة مزدحمة، فتوقف الحذف. أعد المحاولة بعد دقائق. حُذف حتى الآن: %s'), 'failN' => t('منشورات تعذّر حذفها: %s'), 'lockN' => t('منشورات على حسابات لا تملك إدارتها، ولم تُحذف: %s'), 'close' => t('إغلاق')],
      'more' => t('+%s كمان'), 'newHere' => t('منشور جديد في هذا اليوم'), 'keysTitle' => t('اختصارات الكيبورد'),
      'keys' => array_values(array_filter([$mk ? ['n', t('منشور جديد')] : null, ['/', t('البحث')], ['v', t('قائمة / تقويم')], ['← →', t('الشهر السابق / التالي (في التقويم)')], ['j / k', t('المنشور التالي / السابق')], ['Enter', t('افتح المنشور')], ['x', t('حدّد المنشور')], ['?', t('الاختصارات')]]))], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/mention.js?v=<?= asset_v('assets/mention.js') ?>"></script><script src="assets/posts.js?v=<?= asset_v('assets/posts.js') ?>"></script>
    <?php
}, ['full' => true]);
