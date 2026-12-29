<?php
/* النشر المتقدم: تعديل منشور، طوابير النشر، الرفع بالجملة، الكمبوزر المتقدم */

function pub_get_post(Zernio $z, string $id): array
{
    $r = $z->request('GET', '/v1/posts/' . rawurlencode($id));
    return $r['post'] ?? $r;
}

function pub_update_post(Zernio $z, string $id, array $payload): array
{
    if (!empty($payload['mediaItems']) && is_array($payload['mediaItems'])) $payload['mediaItems'] = Zernio::uniqueMedia($payload['mediaItems']);
    $old = null; try { $old = pub_get_post($z, $id); } catch (Throwable $e) {} // قبل التعديل، لسجل النسخ
    $r = $z->request('PUT', '/v1/posts/' . rawurlencode($id), [], $payload);
    if ($old && function_exists('pver_add')) pver_add($id, $old, $payload);
    return $r;
}

function pub_edit_published(Zernio $z, string $id, string $platform, string $content, ?string $accountId = null): array
{
    $body = ['platform' => $platform, 'content' => $content];
    if ($accountId) $body['accountId'] = $accountId;
    return $z->request('POST', '/v1/posts/' . rawurlencode($id) . '/edit', [], $body);
}

function pub_retry_post(Zernio $z, string $id): array
{
    return $z->request('POST', '/v1/posts/' . rawurlencode($id) . '/retry');
}

function pub_unpublish(Zernio $z, string $id, string $platform, ?string $accountId = null): array
{
    $body = ['platform' => $platform];
    if ($accountId) $body['accountId'] = $accountId;
    return $z->request('POST', '/v1/posts/' . rawurlencode($id) . '/unpublish', [], $body);
}

/** المنصات اللي Zernio بيسمح تعديل منشورها بعد النشر */
function pub_editable_platforms(): array
{
    return ['twitter', 'discord', 'facebook', 'reddit', 'linkedin', 'telegram', 'pinterest', 'googlebusiness', 'youtube', 'slack'];
}

/** المنصات اللي ينفع نمسح المنشور من عليها */
function pub_unpublishable_platforms(): array
{
    return ['threads', 'facebook', 'twitter', 'linkedin', 'youtube', 'pinterest', 'reddit', 'bluesky', 'googlebusiness', 'telegram'];
}

/** accountId ممكن يرجع نص أو object */
function pub_acc_id($acc): string
{
    return is_array($acc) ? (string)($acc['_id'] ?? '') : (string)$acc;
}

/* ---------- الطوابير ---------- */

function pub_queues(Zernio $z, string $profileId): array
{
    return $z->request('GET', '/v1/queue/slots', ['profileId' => $profileId, 'all' => 'true'])['queues'] ?? [];
}

/** بصمة ما يراه المستخدم من الطابور: تختلف إن عدّله غيره */
function pub_queue_ver(array $q): string { return substr(sha1(json_encode([$q['name'] ?? '', $q['slots'] ?? [], $q['active'] ?? true, $q['timezone'] ?? '', !empty($q['isDefault'])])), 0, 16); }
/** بصمة المنشور كما يراه من يعدّله: تختلف إن غيّر زميل نصه أو موعده أو وسائطه أو حساباته */
function pub_post_ver(array $p): string
{
    $pl = array_map(function ($x) { $d = (array)($x['platformSpecificData'] ?? []); ksort($d); return [function_exists('pub_acc_id') ? pub_acc_id($x['accountId'] ?? '') : '', (string)($x['customContent'] ?? ''), $d]; }, array_values((array)($p['platforms'] ?? [])));
    usort($pl, function ($a, $b) { return strcmp($a[0], $b[0]); }); $rc = (array)($p['recycling'] ?? []);
    return substr(sha1(json_encode([(string)($p['content'] ?? ''), (string)($p['status'] ?? ''), (int)strtotime((string)($p['scheduledFor'] ?? '')), array_map(function ($m) { return explode('?', (string)($m['url'] ?? ''))[0]; /* الرابط الموقّع يتغير في كل قراءة */ }, array_values((array)($p['mediaItems'] ?? []))), $pl, [!empty($rc['enabled']), $rc['gap'] ?? 0, $rc['gapFreq'] ?? '']])), 0, 16);
}
function pub_queue_create(Zernio $z, array $body): array
{
    return $z->request('POST', '/v1/queue/slots', [], $body);
}

function pub_queue_update(Zernio $z, array $body): array
{
    return $z->request('PUT', '/v1/queue/slots', [], $body);
}

/** منشورات أُضيفت «إلى الطابور»: 1 ما زالت على موعده، و0 نقلها أحد يدويًّا بعدها */
function pub_queue_mode_ids(int $wid): array
{
    $ids = [];
    $q = db()->prepare("SELECT action, details FROM activity_log WHERE workspace_id = ? AND action IN ('post.create_pro', 'post.reschedule', 'post.shift') AND created_at > DATE_SUB(NOW(), INTERVAL 120 DAY) ORDER BY id"); $q->execute([$wid]);
    foreach ($q->fetchAll() as $r) {
        $d = (string)$r['details'];
        if ($r['action'] === 'post.create_pro') { if (strpos($d, '"mode":"queue"') !== false && preg_match('/"id":"([^"]+)"/', $d, $m)) $ids[$m[1]] = 1; }
        elseif (isset($ids[$k = (string)strtok($d, ' ')])) $ids[$k] = 0; // نقله أحد إلى موعد اختاره بنفسه
    }
    return $ids;
}

/**
 * حفظ الطابور مع إعادة توزيع كل منشوراته. خدمة النشر توزّع منشورات الاتصال صاحب الطابور فقط؛
 * أما حسابات بقية الاتصالات فمنشوراتها عندها مجدولة بلا طابور، فننقلها هنا:
 * نسخة منشور موجود في الطابور تأخذ موعده، وغيرها يأخذ أقرب موعد فارغ بالترتيب نفسه.
 * يرجّع ['moved' => عدد, 'failed' => عدد, 'left' => عدد بلا موعد, 'why' => سبب]
 */
function pub_queue_redistribute(Zernio $z, array $body): array
{
    $so = ZernioMulti::$solo; ZernioMulti::$solo = true; try { return pub_queue_redistribute1($z, $body); } finally { ZernioMulti::$solo = $so; } // كل جزء يُنقل وحده
}
function pub_queue_redistribute1(Zernio $z, array $body): array
{
    $multi = $z instanceof ZernioMulti && $z->isMulti(); $pid = (string)$body['profileId']; $qid = (string)$body['queueId'];
    $res = ['moved' => 0, 'failed' => 0, 'left' => 0, 'why' => ''];
    $ts = function ($p) { return (int)strtotime((string)($p['scheduledFor'] ?? '')); }; $txt = function ($p) { return trim((string)($p['content'] ?? '')); };
    if (!$multi) {
        $get = function () use ($z, $pid) { $was = Zernio::$noCache; Zernio::$noCache = true; try { $o = []; foreach ((array)($z->posts(['status' => 'scheduled', 'limit' => 100, 'profileId' => $pid])['posts'] ?? []) as $p) $o[(string)$p['_id']] = $p; return [0 => $o]; } finally { Zernio::$noCache = $was; } };
        $own = 0;
    } else { $get = function () use ($z) { return $z->scheduledByConnection(); }; $own = $z->connectionOfProfile($pid); }
    $isDef = true; foreach (pub_queues($z, $pid) as $q) if ((string)$q['_id'] === $qid) $isDef = !empty($q['isDefault']);
    $inQ = function ($p) use ($qid, $isDef) { return !empty($p['queuedFromProfile']) && ((string)($p['queueId'] ?? '') === $qid || (empty($p['queueId']) && $isDef)); };
    $before = $get(); $now = time();
    // منشورات بقية الاتصالات التي دخلت من الطابور: من السجل، أو نسخة من منشور في الطابور بموعده نفسه
    $log = pub_queue_mode_ids((int)ws('id')); $was = []; $others = [];
    foreach ($before[$own] ?? [] as $id => $p) if ($inQ($p)) $was[$id] = $p;
    foreach ($before as $cid => $list) if ($cid !== $own) foreach ($list as $id => $p) {
        if ($ts($p) <= $now + 60) continue;
        $pair = ''; foreach ($was as $wid => $w) if ($txt($w) === $txt($p) && $txt($p) !== '') { $pair = $wid; if ($ts($w) === $ts($p)) break; }
        $same = $pair !== '' && $ts($was[$pair]) === $ts($p);
        // المنقول يدويًّا يُترك، إلا إن كان نسخة من منشور في الطابور: النسختان تُنشران معًا
        if ($same || (isset($log[$id]) && $isDef && ($log[$id] || $pair !== ''))) $others[$id] = ['p' => $p, 'pair' => $pair];
    }
    pub_queue_update($z, ['reshuffleExisting' => true] + $body);
    if (empty($body['active'])) return $res;
    // ننتظر حتى تستقر المواعيد الجديدة عند خدمة النشر
    $slots = array_values(array_filter(array_map(function ($s) { return (int)strtotime(is_array($s) ? (string)($s['scheduledFor'] ?? $s['time'] ?? '') : (string)$s); }, pub_queue_preview($z, $pid, $qid, 100)), function ($t) { return $t > time() + 300; }));
    $ok = array_flip($slots);
    for ($i = 0; $i < 4; $i++) {
        $after = $get(); $off = 0; foreach (array_intersect_key($after[$own] ?? [], $was) as $p) if ($slots && $ts($p) <= end($slots) && $ts($p) > time() + 300 && !isset($ok[$ts($p)])) $off++;
        if (!$off) break; usleep(1200000);
    }
    foreach ($was as $id => $p) if (isset($after[$own][$id]) && $ts($after[$own][$id]) !== $ts($p)) $res['moved']++;
    if (!$others) return $res;
    $busy = []; foreach ($after as $cid => $list) foreach ($list as $id => $p) if (!isset($others[$id])) $busy[$ts($p)] = 1;
    uasort($others, function ($a, $b) use ($ts) { return $ts($a['p']) <=> $ts($b['p']); });
    @set_time_limit(280); $end = time() + 170; $free = array_values(array_filter($slots, function ($t) use ($busy) { return !isset($busy[$t]); }));
    foreach ($others as $id => $o) {
        $to = $o['pair'] !== '' && isset($after[$own][$o['pair']]) ? $ts($after[$own][$o['pair']]) : (int)array_shift($free);
        if ($to <= time() + 60 || time() > $end) { $res['left']++; continue; }
        if ($to === $ts($o['p'])) continue;
        try { ps_reschedule($z, (string)$id, new DateTime('@' . $to)); $res['moved']++; }
        catch (Throwable $e) { $res['failed']++; if ($res['why'] === '') $res['why'] = ps_err($e); error_log('queue redistribute: ' . $e->getMessage()); }
    }
    return $res;
}

/** المنشورات المنتظرة في كل طابور: [رقم الطابور => ['n' => العدد, 'last' => آخر موعد]] */
function pub_queue_waiting(Zernio $z, string $pid, array $queues): array
{
    $out = []; $def = ''; foreach ($queues as $q) { $out[(string)$q['_id']] = ['n' => 0, 'last' => '']; if (!empty($q['isDefault'])) $def = (string)$q['_id']; }
    if ($z instanceof ZernioMulti && $z->isMulti()) { $all = $z->scheduledByConnection(); $own = $z->connectionOfProfile($pid); }
    else { $own = 0; $all = [0 => []]; for ($pg = 1; $pg <= 5; $pg++) { $l = (array)($z->posts(['status' => 'scheduled', 'limit' => 100, 'page' => $pg, 'profileId' => $pid])['posts'] ?? []); foreach ($l as $p) if (!empty($p['_id'])) $all[0][(string)$p['_id']] = $p; if (count($l) < 100) break; } }
    $log = count($all) > 1 ? pub_queue_mode_ids((int)ws('id')) : [];
    foreach ($all as $cid => $list) foreach ($list as $id => $p) {
        $t = (string)($p['scheduledFor'] ?? ''); if ($t === '' || strtotime($t) < time()) continue;
        if ($cid === $own) { if (empty($p['queuedFromProfile'])) continue; $k = (string)($p['queueId'] ?? '') ?: $def; } else { if (empty($log[$id])) continue; $k = $def; } // بقية الاتصالات: من سجل الإضافة إلى الطابور
        if (!isset($out[$k])) continue; $out[$k]['n']++; if ($out[$k]['last'] === '' || strtotime($t) > strtotime($out[$k]['last'])) $out[$k]['last'] = $t;
    }
    return $out;
}

/** اسم المنطقة الزمنية كما يفهمه المستخدم: «توقيت السعودية (GMT+3)» بدل Asia/Riyadh */
function pub_tz_label(string $tz): string
{
    static $memo = []; if (isset($memo[$tz])) return $memo[$tz];
    try { $o = intdiv((new DateTime('now', new DateTimeZone($tz)))->getOffset(), 60); } catch (Throwable $e) { return $tz; }
    $g = 'GMT' . ($o ? ($o < 0 ? '-' : '+') . intdiv(abs($o), 60) . (abs($o) % 60 ? ':' . sprintf('%02d', abs($o) % 60) : '') : ''); $n = '';
    foreach (countries() as $cc => $c) if (cx_zones((string)$cc) === [$tz]) { $n = (string)($c[lang() === 'ar' ? 'ar' : 'en'] ?? ''); break; }
    if ($n === '') $n = str_replace('_', ' ', (string)substr((string)strrchr('/' . $tz, '/'), 1));
    return $memo[$tz] = t('توقيت %s', $n) . ' (' . "\u{2066}" . $g . "\u{2069}" . ')';
}
/** عدد المواعيد بصيغة العدد العربية الصحيحة */
function pub_queue_n(int $n): string { $f = pub_queue_nf(); $m = $n % 100; return $n === 1 ? $f[0] : ($n === 2 ? $f[1] : str_replace('%s', (string)$n, $m >= 3 && $m <= 10 ? $f[2] : ($m >= 11 ? $f[3] : $f[4]))); }
function pub_queue_nf(): array { return [t('موعد واحد في الأسبوع'), t('موعدان في الأسبوع'), t('%s مواعيد في الأسبوع'), t('%s موعدًا في الأسبوع'), t('%s موعد في الأسبوع')]; }
/** إعادة توزيع بعد إرسال الصفحة: الحالة محفوظة لتعرضها صفحة الطوابير. توقف قبل النهاية يظهر بعد خمس دقائق */
function pub_queue_rs(?array $v = null): ?array
{
    $k = 'q_rs_' . (int)ws('id'); if ($v !== null) { save_setting($k, json_encode($v, JSON_UNESCAPED_UNICODE)); return $v; }
    $q = db()->prepare('SELECT value FROM settings WHERE name = ?'); $q->execute([$k]); $x = json_decode((string)$q->fetchColumn(), true); if (!is_array($x)) return null;
    if (($x['s'] ?? '') === 'run' && time() - (int)$x['at'] > 300) $x['s'] = 'cut';
    return $x;
}

/**
 * ينقل منشورات طابور إلى مواعيد طابور آخر. خدمة النشر تختار أقرب موعد فارغ بنفسها، ونتأكد بقراءة المنشور بعدها.
 * نسخة المنشور على اتصال آخر (بلا طابور هناك) تلحقه إلى الموعد نفسه.
 */
function pub_queue_move(Zernio $z, string $pid, string $from, string $to): array
{
    $res = ['moved' => 0, 'failed' => 0, 'why' => '']; $was = Zernio::$noCache; Zernio::$noCache = true; $so = ZernioMulti::$solo; ZernioMulti::$solo = true; @set_time_limit(280); $end = time() + 200;
    try {
        if ($z instanceof ZernioMulti && $z->isMulti()) { $all = $z->scheduledByConnection(); $own = $z->connectionOfProfile($pid); }
        else { $own = 0; $all = [0 => []]; for ($pg = 1; $pg <= 5; $pg++) { $l = (array)($z->posts(['status' => 'scheduled', 'limit' => 100, 'page' => $pg, 'profileId' => $pid])['posts'] ?? []); foreach ($l as $p) if (!empty($p['_id'])) $all[0][(string)$p['_id']] = $p; if (count($l) < 100) break; } }
        $ts = function ($p) { return (int)strtotime((string)($p['scheduledFor'] ?? '')); }; $txt = function ($p) { return trim((string)($p['content'] ?? '')); };
        $list = array_filter($all[$own] ?? [], function ($p) use ($from, $ts) { return !empty($p['queuedFromProfile']) && (string)($p['queueId'] ?? '') === $from && $ts($p) > time() + 60; });
        uasort($list, function ($a, $b) use ($ts) { return $ts($a) <=> $ts($b); }); $used = [];
        foreach ($list as $id => $p) {
            if (time() > $end) { $res['failed']++; continue; }
            try {
                try { pub_update_post($z, (string)$id, ['queuedFromProfile' => $pid, 'queueId' => $to]); } catch (ZernioException $e) { if (ps_sure_fail($e)) throw $e; } // رد ضائع: القراءة التالية تحسم
                $now = pub_get_post($z, (string)$id);
                if ((string)($now['queueId'] ?? '') !== $to || $ts($now) <= time()) throw new ZernioException(t('لم تؤكد خدمة النشر نقل المنشور.'));
                $res['moved']++;
            } catch (Throwable $e) { $res['failed']++; if ($res['why'] === '') $res['why'] = ps_err($e); error_log('queue move: ' . $e->getMessage()); continue; }
            if ($txt($p) !== '') foreach ($all as $cid => $l) if ($cid !== $own) foreach ($l as $oid => $o) if (!isset($used[$oid]) && $ts($o) === $ts($p) && $txt($o) === $txt($p)) {
                $used[$oid] = 1; try { ps_reschedule($z, (string)$oid, new DateTime('@' . $ts($now))); } catch (Throwable $e) { $res['failed']++; if ($res['why'] === '') $res['why'] = ps_err($e); }
            }
        }
    } finally { Zernio::$noCache = $was; ZernioMulti::$solo = $so; }
    return $res;
}

function pub_queue_delete(Zernio $z, string $profileId, string $queueId): array
{
    return $z->request('DELETE', '/v1/queue/slots', ['profileId' => $profileId, 'queueId' => $queueId]);
}

function pub_queue_preview(Zernio $z, string $profileId, ?string $queueId = null, int $count = 10): array
{
    return $z->request('GET', '/v1/queue/preview', ['profileId' => $profileId, 'queueId' => $queueId, 'count' => $count])['slots'] ?? [];
}

/** طابور يصلح للنشر: مفعّل وله مواعيد. الأساسي أولًا. null = لا يوجد */
function pub_queue_ready(array $queues): ?array
{
    $ok = array_values(array_filter($queues, function ($q) { return is_array($q) && (!isset($q['active']) || $q['active']) && !empty($q['slots']); }));
    foreach ($ok as $q) if (!empty($q['isDefault'])) return $q;
    return $ok[0] ?? null;
}

/** يوجّه المنشور إلى طابور مفعّل: الأساسي، أو البديل المفعّل إن كان الأساسي متوقفًا. خطأ واضح إن لم يوجد. تعذّر القراءة لا يمنع الإرسال */
function pub_queue_use(Zernio $z, array &$p, ?string $profileId): void
{
    static $memo = []; unset($p['queueId']); $p['queuedFromProfile'] = $profileId; $pid = (string)$profileId; if ($pid === '') return;
    if (!array_key_exists($pid, $memo)) { try { $memo[$pid] = pub_queues($z, $pid); } catch (Throwable $e) { error_log('queue pick: ' . $e->getMessage()); return; } }
    $q = pub_queue_ready($memo[$pid]); if (!$q) throw new ZernioException(t('لا يوجد طابور مفعّل له مواعيد. فعّل الطابور أو أضف مواعيده، أو اختر «جدولة».'), 400);
    if (empty($q['isDefault']) && !empty($q['_id'])) $p['queueId'] = (string)$q['_id'];
}

/** بصمة نص قصيرة، تُحسب بالطريقة نفسها في compose-ux.js للتنبيه إلى تكرار النشر */
function pub_text_hash(string $t): string
{
    $t = trim(preg_replace('/\s+/u', ' ', $t) ?? $t); if ($t === '') return '';
    $h = 2166136261; foreach (unpack('n*', mb_convert_encoding($t, 'UTF-16BE', 'UTF-8')) as $c) $h = (($h ^ $c) * 16777619) & 0xffffffff;
    return dechex($h);
}

/** حالة كل منصة من رد خدمة النشر (منشور واحد أو أجزاء موزعة على أكثر من اتصال) */
function pub_result_rows(array $r): array
{
    $rows = [];
    foreach (!empty($r['posts']) ? (array)$r['posts'] : [$r] as $x) { $p = (array)($x['post'] ?? $x);
        foreach ((array)($p['platforms'] ?? []) as $pl) { if (!is_array($pl)) continue; $a = $pl['accountId'] ?? '';
            $u = (string)($pl['platformPostUrl'] ?? '');
            $rows[] = ['p' => (string)($pl['platform'] ?? ''), 'a' => pub_acc_id($a), 's' => (string)($pl['status'] ?? ($p['status'] ?? '')), 'u' => preg_match('~^https://~i', $u) ? $u : '', 'e' => mb_substr((string)($pl['errorMessage'] ?? ($pl['error'] ?? '')), 0, 300)]; } }
    return $rows;
}

/** أيام الأسبوع بترتيب Zernio (0 = الأحد) */
function pub_weekdays(): array
{
    return [t('الأحد'), t('الاتنين'), t('التلات'), t('الأربع'), t('الخميس'), t('الجمعة'), t('السبت')];
}

/* ---------- الرفع بالجملة ---------- */

function pub_bulk_upload(Zernio $z, string $path, bool $dryRun): array
{
    $q = $dryRun ? '?dryRun=true' : '';
    return $z->request('POST', '/v1/posts/bulk-upload' . $q, [], ['file' => new CURLFile($path, 'text/csv', 'posts.csv')], true);
}

/* ---------- أدوات ---------- */

/** رسائل منصات النشر المعروفة بصياغة واضحة بلغة الواجهة؛ غير المعروف يعود كما هو */
function pub_err_text(string $msg): string
{
    if (preg_match('/Instagram posts require media/i', $msg)) return t('إنستغرام لا ينشر بلا صورة أو فيديو. أضف صورة أو فيديو.');
    if (preg_match('/TikTok video posts only support a single video/i', $msg)) return t('تيك توك يقبل فيديو واحدًا وحده في المنشور، بلا فيديو ثانٍ ولا صور معه. أزِل ما عدا الفيديو، أو أزِل حساب تيك توك من هذا المنشور.');
    return $msg;
}
function pub_validate_post(Zernio $z, array $payload): array
{
    return $z->request('POST', '/v1/tools/validate/post', [], $payload);
}

function pub_pinterest_boards(Zernio $z, string $accountId): array
{
    return $z->request('GET', '/v1/accounts/' . rawurlencode($accountId) . '/pinterest-boards')['boards'] ?? [];
}
