<?php
/* النشر المتقدم: تعديل منشور، طوابير النشر، الرفع بالجملة، الكمبوزر المتقدم */

function pub_get_post(Zernio $z, string $id): array
{
    $r = $z->request('GET', '/v1/posts/' . rawurlencode($id));
    return $r['post'] ?? $r;
}

/** $old: المنشور قبل التعديل إن كان المستدعي قرأه، ليُحفظ نصه في سجل النسخ بلا قراءة ثانية */
function pub_update_post(Zernio $z, string $id, array $payload, ?array $old = null): array
{
    if (!empty($payload['mediaItems']) && is_array($payload['mediaItems'])) $payload['mediaItems'] = Zernio::uniqueMedia($payload['mediaItems']);
    $txt = array_key_exists('content', $payload) || isset($payload['platforms']); // تغيير الموعد أو الطابور وحده لا نسخة له
    if ($txt && !$old) try { $old = pub_get_post($z, $id); } catch (Throwable $e) { error_log('post version not kept ' . $id . ': ' . $e->getMessage()); }
    $r = $z->request('PUT', '/v1/posts/' . rawurlencode($id), [], $payload);
    if ($txt && $old && function_exists('pver_add')) pver_add($id, $old, $payload);
    if ($txt && function_exists('cpl_text_sync')) try { cpl_text_sync($id, $payload); } catch (Throwable $e) { error_log('plan text not synced ' . $id . ': ' . $e->getMessage()); } // المنشور عُدّل فعلًا: خطأ هنا لا يُعرض كفشل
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
    $q = db()->prepare("SELECT action, details FROM activity_log WHERE workspace_id = ? AND action IN ('post.create_pro', 'post.reschedule', 'post.shift', 'post.update', 'post.approve', 'post.bulk_direct', 'content_bank.queue') AND created_at > DATE_SUB(NOW(), INTERVAL 120 DAY) ORDER BY id"); $q->execute([$wid]);
    foreach ($q->fetchAll() as $r) {
        $d = (string)$r['details'];
        if (in_array($r['action'], ['post.create_pro', 'post.approve', 'post.bulk_direct', 'content_bank.queue'], true)) { if (strpos($d, '"mode":"queue"') !== false && preg_match('/"id":"([^"]+)"/', $d, $m)) $ids[$m[1]] = 1; continue; }
        $j = $d !== '' && $d[0] === '{' ? json_decode($d, true) : null; $k = is_array($j) ? (string)($j['id'] ?? '') : (string)strtok($d, ' ');
        if ($r['action'] === 'post.update' && ($j['mode'] ?? '') === 'queue') { $ids[$k] = 1; continue; } // أُعيد إلى الطابور من المحرر
        if (isset($ids[$k]) && ($r['action'] !== 'post.update' || !empty($j['moved']))) $ids[$k] = 0; // نقله أحد إلى موعد اختاره بنفسه. تعديل النص وحده لا يُعد نقلًا
    }
    return $ids;
}

/**
 * حفظ الطابور مع إعادة توزيع منشوراته. خدمة النشر توزّع منشورات الاتصال صاحب الطابور؛
 * وما دخل منه إلى بقية الاتصالات يرجع في others لتنقله الخطة (queue_redist.php). يُستدعى و ZernioMulti::$solo مفعّل
 */
function pub_queue_redistribute1(Zernio $z, array $body): array
{
    $pid = (string)$body['profileId']; $qid = (string)$body['queueId']; $ts = function ($p) { return (int)strtotime((string)($p['scheduledFor'] ?? '')); }; $txt = function ($p) { return trim((string)($p['content'] ?? '')); };
    [$before, $own] = prq_all($z, $pid); $isDef = true; foreach (pub_queues($z, $pid) as $q) if ((string)$q['_id'] === $qid) $isDef = !empty($q['isDefault']);
    $log = pub_queue_mode_ids((int)ws('id')); $was = []; $others = []; $res = ['moved' => 0];
    foreach ($before[$own] ?? [] as $id => $p) if (!empty($p['queuedFromProfile']) && ((string)($p['queueId'] ?? '') === $qid || (empty($p['queueId']) && $isDef))) $was[$id] = $p;
    foreach ($before as $cid => $list) if ($cid !== $own) foreach ($list as $id => $p) {
        if ($ts($p) <= time() + 60) continue;
        $pair = ''; foreach ($was as $wid => $w) if ($txt($w) === $txt($p) && $txt($p) !== '') { $pair = $wid; if ($ts($w) === $ts($p)) break; }
        $same = $pair !== '' && $ts($was[$pair]) === $ts($p);
        // المنقول يدويًّا يُترك، إلا إن كان نسخة من منشور في الطابور: النسختان تُنشران معًا
        if ($same || (isset($log[$id]) && $isDef && ($log[$id] || $pair !== ''))) $others[$id] = $p;
    }
    pub_queue_update($z, ['reshuffleExisting' => true] + $body); $after = $before; $ids = array_flip(array_map('strval', array_keys($was)));
    // ننتظر حتى تستقر المواعيد الجديدة عند خدمة النشر
    if ($was) { $ok = array_flip(prq_slots((array)$body['slots'], (string)$body['timezone'], count($was) * 2 + 50));
        for ($i = 0; $i < 4; $i++) { if ($i) usleep(1500000); $after = prq_all($z, $pid)[0]; $off = 0; foreach (array_intersect_key($after[$own] ?? [], $ids) as $p) if ($ts($p) > time() + 300 && !isset($ok[$ts($p)])) $off++; if (!$off) break; } }
    foreach ($was as $id => $p) if (isset($after[$own][$id]) && $ts($after[$own][$id]) !== $ts($p)) $res['moved']++;
    return $res + ['after' => $after, 'own' => $own, 'others' => $others, 'was' => $was];
}

/** المنشورات المنتظرة في كل طابور: [رقم الطابور => ['n' => العدد, 'last' => آخر موعد]]. $live قبل قرار لا رجعة فيه، و$cut: العدد أقل من الحقيقي */
function pub_queue_waiting(Zernio $z, string $pid, array $queues, bool $live = true, ?bool &$cut = null): array
{
    $out = []; foreach (pub_queue_members($z, $pid, $queues, $live, $cut) as $k => $l) $out[$k] = ['n' => count($l), 'last' => $l ? array_reduce($l, function ($a, $b) { return $a === '' || strtotime($b) > strtotime($a) ? $b : $a; }, '') : ''];
    return $out;
}
/** أرقام المنشورات المنتظرة ومواعيدها: [رقم الطابور => [رقم المنشور => الموعد]] */
function pub_queue_members(Zernio $z, string $pid, array $queues, bool $live = true, ?bool &$cut = null): array
{
    $out = []; $def = ''; foreach ($queues as $q) { $out[(string)$q['_id']] = []; if (!empty($q['isDefault'])) $def = (string)$q['_id']; }
    [$all, $own] = prq_all($z, $pid, $live, $cut);
    $log = count($all) > 1 ? pub_queue_mode_ids((int)ws('id')) : [];
    foreach ($all as $cid => $list) foreach ($list as $id => $p) {
        $t = (string)($p['scheduledFor'] ?? ''); if ($t === '' || strtotime($t) < time()) continue;
        if ($cid === $own) { if (empty($p['queuedFromProfile'])) continue; $k = (string)($p['queueId'] ?? '') ?: $def; } else { if (empty($log[$id])) continue; $k = $def; } // بقية الاتصالات: من سجل الإضافة إلى الطابور
        if (isset($out[$k])) $out[$k][(string)$id] = $t;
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
    if (($x['s'] ?? '') === 'run' && empty($x['job']) && time() - (int)$x['at'] > 300) $x['s'] = 'cut';
    return $x;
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

/** الطوابير الصالحة للاختيار، الأساسي أولًا: [['id', 'n' الاسم, 'def', 'blk' هل تقع مواعيد منه في وقت ممنوع]] */
function pub_queue_choices(array $queues): array
{
    $o = []; foreach ($queues as $q) if (is_array($q) && pub_queue_ready([$q])) $o[] = ['id' => (string)($q['_id'] ?? ''), 'n' => trim((string)($q['name'] ?? '')) !== '' ? (string)$q['name'] : t('بلا اسم'), 'def' => !empty($q['isDefault']) ? 1 : 0, 'blk' => pub_queue_black($q)];
    usort($o, function ($a, $b) { return $b['def'] <=> $a['def']; }); return $o;
}
/** كم موعدًا أسبوعيًّا من الطابور يقع في وقت منعت الشركة النشر فيه (الأوقات الممنوعة بتوقيت الشركة) */
function pub_queue_black(array $q): int
{
    $tz = (string)($q['timezone'] ?? ''); $tz = new DateTimeZone(in_array($tz, timezone_identifiers_list(), true) ? $tz : site_timezone()); $st = new DateTimeZone(site_timezone()); $n = 0;
    foreach ((array)($q['slots'] ?? []) as $s) { if (!preg_match('/^(\d{1,2}):(\d{2})/', (string)($s['time'] ?? ''), $m)) continue;
        $d = new DateTime('now', $tz); $d->modify('+' . (((int)($s['dayOfWeek'] ?? 0) - (int)$d->format('w') + 7) % 7) . ' day')->setTime((int)$m[1], (int)$m[2]); if (ps_blackout($d->setTimezone($st))) $n++; }
    return $n;
}
/** يوجّه المنشور إلى طابور مفعّل: الذي اختاره المستخدم $want، وإلا الأساسي، أو البديل المفعّل إن كان الأساسي متوقفًا. خطأ واضح إن لم يوجد. تعذّر القراءة لا يمنع الإرسال */
function pub_queue_use(Zernio $z, array &$p, ?string $profileId, string $want = ''): void
{
    static $memo = []; unset($p['queueId']); $p['queuedFromProfile'] = $profileId; $pid = (string)$profileId; if ($pid === '') return; if ($want !== '') $p['queueId'] = $want;
    if (!array_key_exists($pid, $memo)) { try { $memo[$pid] = pub_queues($z, $pid); } catch (Throwable $e) { error_log('queue pick: ' . $e->getMessage()); return; } }
    unset($p['queueId']); if ($want !== '') { $q = pub_queue_ready(array_filter($memo[$pid], function ($x) use ($want) { return (string)($x['_id'] ?? '') === $want; })); if (!$q) throw new ZernioException(t('الطابور الذي اخترته متوقف أو حُذف. اختر طابورًا آخر.'), 400); }
    else $q = pub_queue_ready($memo[$pid]);
    if (!$q) throw new ZernioException(t('لا يوجد طابور مفعّل له مواعيد. فعّل الطابور أو أضف مواعيده، أو اختر «جدولة».'), 400);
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
/** أخطاء المنصات الشائعة بلغة المستخدم، أو null إن لم نعرف الرسالة */
function pub_err_dict(string $msg): ?string
{
    if (preg_match('/Instagram posts require media/i', $msg)) return t('إنستغرام لا ينشر بلا صورة أو فيديو. أضف صورة أو فيديو.');
    if (preg_match('/TikTok video posts only support a single video/i', $msg)) return t('تيك توك يقبل فيديو واحدًا وحده في المنشور، بلا فيديو ثانٍ ولا صور معه. أزِل ما عدا الفيديو، أو أزِل حساب تيك توك من هذا المنشور.');
    if (lang() !== 'ar') return null; // الرسالة الأصلية إنجليزية وأدق
    $n = preg_match('/(\d[\d,]{1,6})\s*(?:-\s*)?char/i', $msg, $m) ? $m[1] : '';
    foreach ([
        '/rate.?limit|too many (requests|posts|calls)|quota/i' => 'بلغنا حد الطلبات المسموح على المنصة. انتظر قليلًا ثم أعد المحاولة.',
        '/(token|session|credential|access).{0,40}(expired|invalid|revoked)|(expired|invalid|revoked).{0,20}token|re-?connect|re-?authenticate/i' => 'انتهت صلاحية ربط هذا الحساب. أعد ربطه من صفحة «الحسابات المرتبطة».',
        '/duplicate|already (been )?(posted|published|shared)/i' => 'رفضت المنصة المنشور لأنه مكرر. غيّر نصه ثم أعد المحاولة.',
        '/aspect.?ratio/i' => 'نسبة أبعاد الصورة أو الفيديو لا تناسب المنصة. غيّر المقاس ثم أعد المحاولة.',
        '/(video|duration|reel).{0,40}(too (long|short)|second|minute|duration)/i' => 'مدة الفيديو لا تناسب المنصة. غيّر مدته ثم أعد المحاولة.',
        '/(file|image|video|media|size).{0,40}(too (large|big)|exceed)|exceed.{0,40}\b(MB|GB|file size)\b/i' => 'حجم الملف أكبر من حد المنصة. صغّره ثم أعد المحاولة.',
        '/(unsupported|invalid|not supported).{0,40}(format|type|media|codec|mime)|(format|media type|codec).{0,30}(not supported|unsupported|invalid)/i' => 'صيغة الملف غير مقبولة على المنصة. استخدم JPG أو PNG للصور وMP4 للفيديو.',
        '/(require|must|need|at least).{0,40}(media|image|photo|video)/i' => 'هذا النوع من المنشورات يحتاج صورة أو فيديو. أضف ملفًا ثم أعد المحاولة.',
        '/(download|fetch|retrieve|access).{0,30}(media|image|video|url)/i' => 'لم تستطع المنصة قراءة الملف المرفق. ارفعه من جديد ثم أعد المحاولة.',
        '/spam|policy|policies|violat|community (guidelines|standards)|blocked/i' => 'رفضت المنصة المنشور بسبب سياساتها. راجع النص والصور ثم أعد المحاولة.',
        '/permission|not authorized|unauthori[sz]ed|forbidden|scope/i' => 'الحساب المرتبط لا يملك صلاحية هذا الإجراء. أعد ربطه وامنح كل الصلاحيات المطلوبة.',
        '/(schedul|date|time).{0,40}(past|future)/i' => 'موعد النشر مضى. اختر موعدًا في المستقبل.',
        '/not found|does(n.t| not) exist|no longer (exists|available)/i' => 'لم نجد المنشور أو الحساب على المنصة. ربما حُذف.',
        '/time.?d?.?out|temporar|try again|unavailable|internal (server )?error|unexpected error/i' => 'المنصة لا تستجيب الآن. أعد المحاولة بعد دقائق.',
    ] as $rx => $ar) { if ($n !== '' && preg_match('/exceed|long|max|limit|over/i', $msg)) return t('النص أطول من حد المنصة (%s حرف). اختصره ثم أعد المحاولة.', $n); if (preg_match($rx, $msg)) return t($ar); }
    return null;
}
/** رسالة خدمة النشر أو المنصة للمستخدم. في الواجهة العربية لا تظهر رسالة إنجليزية: ما لا نعرفه يُسجَّل ويُقال معناه */
function pub_err_text(string $msg): string
{
    $raw = preg_match('/^خطأ من Zernio \((\d+)\): (.*)$/us', $msg, $m) ? $m[2] : $msg; if (($d = pub_err_dict($raw)) !== null) return $d;
    if (lang() !== 'ar' || preg_match('/\p{Arabic}/u', $raw) || !preg_match('/[A-Za-z]{3}/', $raw)) return $msg;
    error_log('publish error text: ' . mb_substr($msg, 0, 300));
    return $m ? t('رفضت خدمة النشر الطلب (الرمز %s). راجع المنشور وحساباته ثم أعد المحاولة.', $m[1]) : t('رفضت المنصة الطلب. راجع المنشور وحساباته ثم أعد المحاولة.');
}
function pub_validate_post(Zernio $z, array $payload): array
{
    return $z->request('POST', '/v1/tools/validate/post', [], $payload);
}

function pub_pinterest_boards(Zernio $z, string $accountId): array
{
    return $z->request('GET', '/v1/accounts/' . rawurlencode($accountId) . '/pinterest-boards')['boards'] ?? [];
}

/* ---------- المواعيد الإضافية لمنشور جديد: خطة محفوظة يكملها الخادم بعد فتح الصفحة، وإن توقف أكملتها صفحة المستخدم التالية ---------- */
function cp_xrun_key(): string { return 'cpx.' . (int)ws('id') . '.' . (int)(current_user()['id'] ?? 0); }
function cp_xrun_get(): ?array { $x = mi_cache_get(cp_xrun_key(), 86400); return is_array($x) ? $x : null; }
function cp_xrun_start(string $id, array $payload, array $dates): void
{
    mi_cache_put(cp_xrun_key(), ['id' => $id, 'n' => count($dates), 'i' => 0, 'cur' => -1, 'ok' => 0, 'bad' => [], 'end' => 0, 'at' => time(), 't0' => time(), 'pl' => $payload, 'todo' => array_values($dates)]);
    if (!cp_xrun_get()) throw new RuntimeException('cp_xrun: not saved');
}
function cp_xrun_stalled(): bool { $x = cp_xrun_get(); return $x && !$x['end'] && (int)$x['at'] < time() - 100; }
function cp_xrun_go(Zernio $z, int $sec = 240): void
{
    $lk = 'xrun:' . (int)(current_user()['id'] ?? 0); if (!ps_lock($lk)) return; @ignore_user_abort(true); $end = time() + $sec;
    try {
        $x = cp_xrun_get(); if (!$x || $x['end']) return; $id = $x['id']; $save = function () use (&$x) { $x['at'] = time(); mi_cache_put(cp_xrun_key(), $x); };
        while ($x['i'] < $x['n'] && time() < $end) {
            @set_time_limit(120); $c = cp_xrun_get(); if (!$c || $c['id'] !== $id) return; // منشور أحدث بدأ خطته
            $f = (string)$x['todo'][$x['i']]; $pl = ['scheduledFor' => $f] + $x['pl']; $why = '';
            if ($x['cur'] === $x['i']) ps_unsure($pl, true, (int)$x['t0']); // توقفنا أثناء إنشائه: يُبحث عنه قبل أن يُنشأ ثانية
            $x['cur'] = $x['i']; $save();
            try { ps_create($z, $pl); $x['ok']++; }
            catch (ZernioException $e) { $why = ps_sure_fail($e) ? pub_err_text($e->getMessage()) : t('لم نتأكد من إنشائه. راجع صفحة المنشورات قبل أن تعيده.'); }
            catch (Throwable $e) { error_log('compose extra: ' . $e->getMessage()); $why = t('حدثت مشكلة. حاول مرة أخرى.'); }
            if ($why !== '') $x['bad'][] = str_replace('T', ' ', substr($f, 0, 16)) . ': ' . $why;
            $x['i']++; $save();
        }
        if ($x['i'] >= $x['n']) { $x['end'] = 1; $x['pl'] = $x['todo'] = []; $save(); }
    } finally { ps_unlock($lk); }
}
/** قطع رفع لم يكتمل: تُحذف بعد ساعتين، من المهمة الدورية أيضًا */
function cp_chunks_gc(): int
{
    $n = 0; $d = (defined('UPLOADS_DIR') ? UPLOADS_DIR : dirname(__DIR__, 2) . '/uploads') . '/cache';
    foreach (array_merge(glob($d . '/chunk_*.part') ?: [], glob($d . '/chunk_*.full') ?: []) as $f) if (@filemtime($f) < time() - 7200 && @unlink($f)) $n++;
    return $n;
}
/** يستقبل قطعة من ملف كبير: ['file' => ''] بقيت قطع، أو مساره مجمّعًا (يحذفه المستدعي)، أو ['error', 'code'] */
function cp_chunk_take(): array
{
    $uid = preg_replace('/[^a-zA-Z0-9]/', '', (string)($_POST['uploadId'] ?? '')); if (strlen($uid) < 8 || strlen($uid) > 48) return ['error' => 'bad id', 'code' => 422];
    $idx = max(0, (int)($_POST['index'] ?? 0)); $total = max(1, min(600, (int)($_POST['total'] ?? 1)));
    if ($idx >= $total) return ['error' => 'bad index', 'code' => 422];
    $dir = (defined('UPLOADS_DIR') ? UPLOADS_DIR : dirname(__DIR__, 2) . '/uploads') . '/cache'; @is_dir($dir) || @mkdir($dir, 0775, true);
    $base = $dir . '/chunk_' . (int)ws('id') . '_' . $uid;
    $clean = function () use ($base) { foreach (glob($base . '_*.part') ?: [] as $p) @unlink($p); @unlink($base . '.full'); };
    // تنظيف قطع قديمة (> ساعتين) عبر كل الرفعات
    if ($idx === 0) cp_chunks_gc();
    if (empty($_FILES['chunk']['tmp_name']) || !is_uploaded_file($_FILES['chunk']['tmp_name'])) return ['error' => t('لم تصل القطعة.'), 'code' => 400];
    // كل قطعة في ملف مستقل باسم رقمها: إعادة إرسال نفس الرقم بتستبدل (مفيش تكرار بايتات)، والترتيب مضمون
    $part = $base . '_' . $idx . '.part';
    if (!@move_uploaded_file($_FILES['chunk']['tmp_name'], $part)) return ['error' => t('تعذّر حفظ القطعة.'), 'code' => 500];
    // حد الحجم الكلي (1 جيجا) على مجموع القطع
    $sofar = 0; if ($idx % 20 === 0 || $idx + 1 >= $total) foreach (glob($base . '_*.part') ?: [] as $p) $sofar += (@filesize($p) ?: 0); // الجمع كل 20 قطعة وعند الأخيرة، لا عند كل قطعة
    if ($sofar > 1024 * 1024 * 1024) { $clean(); return ['error' => t('الملف أكبر من الحد (1 جيجا).'), 'code' => 413]; }
    if ($idx + 1 < $total) return ['file' => '']; // لسه فيه قطع
    // آخر قطعة: تأكد إن كل القطع وصلت، جمّعها بالترتيب، افحص النوع فعليًا، ثم ارفع
    for ($i = 0; $i < $total; $i++) { if (!is_file($base . '_' . $i . '.part')) { $clean(); return ['error' => t('لم يكتمل الرفع، حاول مرة أخرى.'), 'code' => 422]; } }
    $full = $base . '.full'; @unlink($full); $out = fopen($full, 'wb');
    if (!$out) { $clean(); return ['error' => t('تعذّر تجميع الملف.'), 'code' => 500]; }
    $okAll = true; for ($i = 0; $i < $total && $okAll; $i++) { $pf = $base . '_' . $i . '.part'; $in = fopen($pf, 'rb'); $okAll = $in && stream_copy_to_stream($in, $out) === filesize($pf); if ($in) fclose($in); if ($okAll) @unlink($pf); } // تُحذف القطعة بعد نسخها: لا نحتاج ضعف حجم الملف
    if (!fclose($out) || !$okAll) { $clean(); return ['error' => t('تعذّر تجميع الملف.'), 'code' => 500]; }
    return ['file' => $full];
}

/** يبني إعدادات كل منصة من خاناتها (صفحة «منشور جديد» والمخزون) */
function cpro_platform_item(array $acc, array $o): array
{
    $p = $acc['platform'];
    $item = ['platform' => $p, 'accountId' => $acc['_id']];
    $custom = trim((string)($o['custom'] ?? ''));
    if ($custom !== '') $item['customContent'] = $custom;
    $d = [];
    $s = function ($k) use ($o) { return trim((string)($o[$k] ?? '')); };
    switch ($p) {
        case 'tiktok':
            $priv = in_array($s('privacy'), ['PUBLIC_TO_EVERYONE', 'MUTUAL_FOLLOW_FRIENDS', 'FOLLOWER_OF_CREATOR', 'SELF_ONLY'], true) ? $s('privacy') : ''; // قيمة ناقصة أو غير معروفة: لا تصير «الكل»، ويُطلب الاختيار قبل النشر
            $d = ($priv !== '' ? ['privacyLevel' => $priv] : []) + ['allowComment' => !empty($o['comment']), 'allowDuet' => !empty($o['duet']), 'allowStitch' => !empty($o['stitch']),
                  'contentPreviewConfirmed' => !empty($o['consent']), 'expressConsentGiven' => !empty($o['consent'])]; // من خانة الإقرار، لا قيمة ثابتة
            break;
        case 'youtube':
            if ($s('title') !== '') $d['title'] = mb_substr($s('title'), 0, 100);
            $d['visibility'] = in_array($s('visibility'), ['public', 'private', 'unlisted'], true) ? $s('visibility') : 'public';
            $d['madeForKids'] = !empty($o['kids']);
            if ($s('first_comment') !== '') $d['firstComment'] = $s('first_comment');
            break;
        case 'pinterest':
            if ($s('board') !== '') $d['boardId'] = $s('board');
            if ($s('title') !== '') $d['title'] = mb_substr($s('title'), 0, 100);
            if ($s('link') !== '') $d['link'] = $s('link');
            break;
        case 'instagram':
            if ($s('type') === 'story') $d['contentType'] = 'story';
            if ($s('type') === 'reel_only') $d['shareToFeed'] = false;
            if ($s('first_comment') !== '' && $s('type') !== 'story') $d['firstComment'] = $s('first_comment');
            break;
        case 'facebook':
            if (in_array($s('type'), ['story', 'reel'], true)) $d['contentType'] = $s('type');
            if ($s('first_comment') !== '' && $s('type') !== 'story') $d['firstComment'] = $s('first_comment');
            break;
        case 'linkedin':
            if ($s('first_comment') !== '') $d['firstComment'] = $s('first_comment');
            if (!empty($o['no_preview'])) $d['disableLinkPreview'] = true;
            break;
    }
    if ($d) $item['platformSpecificData'] = $d;
    return $item;
}
