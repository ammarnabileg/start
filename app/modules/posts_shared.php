<?php
/**
 * أدوات المنشورات المشتركة (صفحة المنشورات + الـ cron): المنصات، الوسائط، UTC، الصياغة بالقواعد، و#19 Evergreen.
 */
/** المنصات بإعداداتها من منشور موجود (عشان التعديل والنسخ مايضيعوش حاجة) */
function ps_platforms(array $p): array
{
    $pls = [];
    foreach ($p['platforms'] ?? [] as $pl) {
        $item = ['platform' => $pl['platform'], 'accountId' => pub_acc_id($pl['accountId'] ?? '')];
        foreach (['customContent', 'platformSpecificData'] as $k) if (!empty($pl[$k])) $item[$k] = $pl[$k];
        $pls[] = $item;
    }
    return $pls;
}

function ps_media(array $p): array
{
    return array_map(function ($m) { return array_intersect_key($m, array_flip(['type', 'url', 'altText', 'thumbnail'])); }, (array)($p['mediaItems'] ?? []));
}

function ps_utc(DateTime $dt): string { $u = clone $dt; $u->setTimezone(new DateTimeZone('UTC')); return $u->format('Y-m-d\TH:i:s.000\Z'); }

/* ---------- حماية المنشورات: الشركة والحسابات المسموحة ومسودات الموافقة ومنع التكرار ---------- */

/** نص خطأ للمستخدم: رسائل خدمة النشر تُعرض مفهومة، وما عداها يُسجَّل ولا يُكشف */
function ps_err(Throwable $e): string
{
    if ($e instanceof ZernioException) return pub_err_text($e->getMessage());
    error_log('posts: ' . $e->getMessage());
    return t('حدث خطأ. حاول مرة أخرى.');
}
/** خطأ أثناء تغيير منشور: انقطاع الخدمة لا يعني أن التغيير لم يتم، فلا يُعرض نص المزوّد التقني */
function ps_err_w(Throwable $e): string
{
    $cut = $e instanceof ZernioException && ((int)$e->status >= 500 || ((int)$e->status === 0 && $e->getMessage() === t('تعذّر الاتصال بخدمة النشر (Zernio) الآن. غالبًا مشكلة مؤقتة؛ حاول مرة أخرى بعد دقائق.')));
    return $cut ? t('لم يصل رد مؤكد من خدمة النشر. حدّث الصفحة وراجع حالة المنشور قبل أن تعيد المحاولة.') : ps_err($e);
}
/** مسودات تنتظر موافقة المدير [رقم المسودة => 1]: التصرف فيها يكون من صفحة الموافقات فقط */
function ps_pending(): array
{
    static $all = []; $w = (int)ws('id'); if (isset($all[$w])) return $all[$w]; $m = [];
    try { $s = db()->prepare("SELECT draft_id FROM post_approvals WHERE workspace_id = ? AND status IN ('pending','approving') AND draft_id <> ''"); $s->execute([(int)ws('id')]); foreach ($s->fetchAll() as $r) $m[(string)$r['draft_id']] = 1; } catch (Throwable $e) {}
    return $all[$w] = $m;
}
/** هل يظهر المنشور للعضو؟ المقيَّد بحسابات محددة يرى منشوراتها وحدها ($all: كل حسابات المنشور يجب أن تكون مسموحة) */
function ps_allowed(array $p, bool $all = false): bool
{
    static $by = []; $k = (int)ws('id') . ':' . (int)($GLOBALS['__mcp_uid'] ?? 0); if (!array_key_exists($k, $by)) $by[$k] = acc_allowed(); $al = $by[$k];
    if ($al === null || empty($p['platforms'])) return true;
    $in = 0; foreach ((array)$p['platforms'] as $pl) if (in_array(pub_acc_id($pl['accountId'] ?? ''), $al, true)) $in++;
    return $all ? $in === count((array)$p['platforms']) : $in > 0;
}
/** منشور من هذه الشركة ومسموح للعضو بتعديله، وليس مسودة تنتظر الموافقة ($write). يُرمى خطأ مفهوم غير ذلك */
function ps_own(Zernio $z, string $id, bool $write = true, bool $pendOk = false): array
{
    if ($write && !$pendOk && isset(ps_pending()[$id])) throw new ZernioException(t('هذه المسودة تنتظر موافقة المدير. وافق عليها أو ارفضها من صفحة «الموافقات».'));
    try { $p = pub_get_post($z, $id); } catch (ZernioException $e) { if ((int)$e->status === 404) throw new ZernioException(t('المنشور غير موجود في هذه الشركة.'), 404); throw $e; }
    $pf = is_array($p['profileId'] ?? null) ? (string)($p['profileId']['_id'] ?? '') : (string)($p['profileId'] ?? ''); $me = (string)zernio_profile();
    if ($pf !== '' && $me !== '' && $pf !== $me) throw new ZernioException(t('المنشور غير موجود في هذه الشركة.'), 404);
    if (!ps_allowed($p, $write)) throw new ZernioException(t('في هذا المنشور حساب لا تملك صلاحية إدارته.'));
    return $p;
}
/** نسخة مسودة من المنشور. العضو المقيَّد تُنسخ له حساباته المسموحة وحدها */
function ps_duplicate(Zernio $z, string $id): string
{
    $p = pub_get_post($z, $id);
    $copy = ['content' => (string)($p['content'] ?? ''), 'isDraft' => true, 'timezone' => site_timezone()];
    if ($m = ps_media($p)) $copy['mediaItems'] = $m;
    $al = acc_allowed(); $pl = ps_platforms($p);
    if ($al !== null) $pl = array_values(array_filter($pl, function ($x) use ($al) { return in_array($x['accountId'], $al, true); }));
    if ($pl) $copy['platforms'] = $pl;
    return (string)(ps_create($z, $copy)['post']['_id'] ?? '');
}

/** قفل قصير باسم العملية حتى نهاية الطلب: طلبان في اللحظة نفسها لا ينفذانها مرتين. إن تعذّر القفل لا تُنفَّذ */
function ps_lock(string $key): bool
{
    try { $q = db()->prepare("SELECT GET_LOCK(CONCAT('ps_', ?), 0)"); $q->execute([substr(sha1((int)ws('id') . ':' . $key), 0, 40)]); return (int)$q->fetchColumn() === 1; } catch (Throwable $e) { error_log('ps_lock: ' . $e->getMessage()); return false; }
}
function ps_unlock(string $key): void
{
    try { $q = db()->prepare("SELECT RELEASE_LOCK(CONCAT('ps_', ?))"); $q->execute([substr(sha1((int)ws('id') . ':' . $key), 0, 40)]); $q->fetchColumn(); } catch (Throwable $e) {}
}
/** نُفّذت هذه العملية على المنشور نفسه قبل ثوانٍ؟ (ضغطة ثانية أو تحديث الصفحة) */
function ps_recent(string $action, string $id, int $sec = 60): bool
{
    try { $q = db()->prepare('SELECT 1 FROM activity_log WHERE workspace_id = ? AND action = ? AND created_at >= NOW() - INTERVAL ' . max(1, $sec) . ' SECOND AND (details = ? OR details LIKE ?) LIMIT 1');
        $q->execute([(int)ws('id'), $action, $id, addcslashes($id, '%_\\') . ' %']); return (bool)$q->fetchColumn(); } catch (Throwable $e) { return false; }
}
/** هل رفضت الخدمة الطلب رفضًا مؤكدًا؟ انقطاع الاتصال و5xx و408 لا تعني أن المنشور لم يُنشأ */
function ps_sure_fail(Throwable $e): bool
{
    $c = $e instanceof ZernioException ? (int)$e->status : 0;
    return $c >= 400 && $c < 500 && $c !== 408;
}
/** منشور أُنشئ فعلًا بالمحتوى والحسابات والموعد نفسها بعد $since: يُبحث عنه قبل إعادة إنشاء لم يصل ردّه */
function ps_twin(Zernio $z, array $pl, int $since, array $skip = []): ?array
{
    $ids = function ($a) { $o = array_unique(array_map(function ($x) { return pub_acc_id($x['accountId'] ?? ''); }, (array)$a)); sort($o); return $o; };
    $want = $ids($pl['platforms'] ?? []); $cov = []; $parts = []; // المنشور المقسّم على أكثر من اتصال يُعرف من أجزائه
    $end = function () use (&$parts) { if ($parts) throw new ZernioPartial(t('وصل المنشور إلى بعض الحسابات فقط. راجع صفحة المنشورات، ثم أرسله إلى الحسابات الباقية وحدها.'), $parts, true); return null; };
    $med = function ($a) { return implode('|', array_map(function ($x) { return (string)($x['url'] ?? ''); }, (array)$a)); };
    $tx = function ($s) { return trim(str_replace("\r\n", "\n", (string)$s)); };
    $at = 0; if (!empty($pl['scheduledFor'])) $at = (new DateTime((string)$pl['scheduledFor'], new DateTimeZone((string)($pl['timezone'] ?? 'UTC'))))->getTimestamp();
    $was = Zernio::$noCache; Zernio::$noCache = true;
    try {
        for ($pg = 1; $pg <= 3; $pg++) {
            Zernio::$lastStale = false;
            $l = (array)($z->posts(['limit' => 100, 'page' => $pg, 'sortBy' => 'created-desc', 'profileId' => zernio_profile()])['posts'] ?? []);
            if (Zernio::$lastStale) throw new ZernioException(t('تعذّر التأكد من المنشورات الآن. حاول بعد قليل.'), 503);
            foreach ($l as $x) {
                if ((int)strtotime((string)($x['createdAt'] ?? '')) < $since) return $end();
                if (isset($skip[(string)($x['_id'] ?? '')])) continue; // معروف أنه لسطر أو طلب آخر
                if ((($x['status'] ?? '') === 'draft') !== !empty($pl['isDraft']) || $tx($x['content'] ?? '') !== $tx($pl['content'] ?? '')) continue;
                $has = $ids($x['platforms'] ?? []); if ($has !== $want && (!$has || array_diff($has, $want) || array_intersect($has, $cov))) continue;
                if ($med($x['mediaItems'] ?? []) !== $med($pl['mediaItems'] ?? [])) continue;
                if ($at && abs((int)strtotime((string)($x['scheduledFor'] ?? '')) - $at) > 90) continue;
                if ($has === $want) return $x;
                $parts[] = $x; $cov = array_merge($cov, $has);
                if (!array_diff($want, $cov)) return $parts[0];
            }
            if (count($l) < 100) return $end();
        }
        return $end();
    } finally { Zernio::$noCache = $was; }
}
/** بصمة ما سيُنشر: النص والحسابات والوسائط والموعد */
function ps_sig(array $pl): string
{
    $a = array_unique(array_map(function ($x) { return pub_acc_id($x['accountId'] ?? ''); }, (array)($pl['platforms'] ?? []))); sort($a); $at = '';
    if (!empty($pl['scheduledFor'])) { try { $at = (string)(new DateTime((string)$pl['scheduledFor'], new DateTimeZone((string)($pl['timezone'] ?? 'UTC'))))->getTimestamp(); } catch (Throwable $e) {} }
    return substr(sha1(json_encode([trim(str_replace("\r\n", "\n", (string)($pl['content'] ?? ''))), $a, array_map(function ($m) { return (string)($m['url'] ?? ''); }, (array)($pl['mediaItems'] ?? [])), $at, !empty($pl['isDraft'])], JSON_INVALID_UTF8_SUBSTITUTE)), 0, 24);
}
/** يسجّل (أو يمسح) إنشاءً لم يصل ردّه: المحاولة التالية بالبصمة نفسها تبحث عن المنشور قبل أن تنشئه */
function ps_unsure(array $pl, bool $on, int $at = 0): void
{
    $k = ps_sig($pl);
    setting_json_edit('ps_unsure_' . (int)ws('id'), function (array $v) use ($k, $on, $at) {
        $v = array_filter($v, function ($t) { return (int)$t > time() - 86400; });
        if ($on) $v[$k] = $v[$k] ?? ($at ?: time()); else unset($v[$k]); // أول محاولة هي بداية البحث
        return array_slice($v, -40, null, true);
    });
}
/**
 * إنشاء منشور لا يتكرر. انقطاع الرد بعد الإنشاء (504 مثلًا) لا يعني أن المنشور لم يُنشأ: نبحث عنه أولًا، وإن لم نجده
 * نسجّل بصمته، فأي إعادة لاحقة تبحث قبل أن تنشئ. يرد ['post' => …]، ومعه 'twin' إن وجدنا منشورًا أُنشئ من قبل.
 * $loose: الموعد محسوب من «الآن» فيختلف بين محاولتين، فلا يدخل في المطابقة.
 */
function ps_create(Zernio $z, array $pl, bool $loose = false): array
{
    $m = $pl; if ($loose) unset($m['scheduledFor']); $k = ps_sig($m);
    if (!ps_lock('new:' . $k)) throw new ZernioException(t('هذا المنشور يُرسل الآن. انتظر لحظات ثم راجع صفحة المنشورات.'), 409);
    try {
        $since = (int)(((array)json_decode((string)setting('ps_unsure_' . (int)ws('id'), '[]'), true))[$k] ?? 0);
        if ($since > time() - 86400) { if ($tw = ps_twin($z, $m, $since - 30)) { ps_unsure($m, false); return ['post' => $tw, 'twin' => true]; } }
        else $since = 0;
        $t0 = time();
        try {
            $r = $z->createPost($pl);
            if ((string)($r['post']['_id'] ?? '') === '' && empty($r['posts'])) throw new ZernioException('no id', 0);
        } catch (Throwable $e) {
            if (ps_sure_fail($e)) { if ($since) ps_unsure($m, false); throw $e; }
            error_log('ps_create: ' . $e->getMessage()); $tw = null;
            // وصل إلى بعض الحسابات فقط: الإعادة تكون للباقي وحده، فنسجّل بصمة الباقي
            $rest = function (ZernioPartial $p) use ($m) { $got = ps_sent_accounts($p); $x = $m; $x['platforms'] = array_values(array_filter((array)($m['platforms'] ?? []), function ($a) use ($got) { return !in_array(pub_acc_id($a['accountId'] ?? ''), $got, true); })); ps_unsure($x, true); return $p; };
            if ($e instanceof ZernioPartial && $e->sent) throw $rest($e);
            try { $tw = ps_twin($z, $m, $t0 - 30); } catch (ZernioPartial $p) { throw $rest($p); } catch (Throwable $e2) { error_log('ps_create twin: ' . $e2->getMessage()); }
            if ($tw) { if ($since) ps_unsure($m, false); return ['post' => $tw, 'twin' => true]; }
            ps_unsure($m, true);
            throw new ZernioException(t('لم يصل رد مؤكد من خدمة النشر، وقد يكون المنشور أُنشئ. أعد المحاولة بعد دقيقة: سنبحث عنه أولًا فلا يتكرر.'), 504);
        }
        if ($since) ps_unsure($m, false);
        return $r;
    } finally { ps_unlock('new:' . $k); }
}
/** الحسابات التي وصل إليها منشور جزئي */
function ps_sent_accounts(ZernioPartial $p): array
{
    $o = []; foreach ($p->sent as $x) foreach ((array)($x['platforms'] ?? []) as $a) if (is_array($a) && ($i = pub_acc_id($a['accountId'] ?? '')) !== '') $o[$i] = $i;
    return array_values($o);
}
/** هل تستقبل هذه المنصة منشورات؟ منصات صفحة «منشور جديد» وحدها، لا حسابات الإعلانات والمراسلة */
function ps_can_post(string $pf): bool { $pf = strtolower($pf); return isset(ps_text_limits()[$pf]) || in_array($pf, ['snapchat', 'discord', 'slack'], true); }
/** حدود طول النص المعروفة لكل منصة (للعدّاد والتنبيه في الصفحات) */
function ps_text_limits(): array
{
    return ['twitter' => 280, 'threads' => 500, 'bluesky' => 300, 'instagram' => 2200, 'tiktok' => 2200, 'linkedin' => 3000, 'facebook' => 63206, 'pinterest' => 500, 'youtube' => 5000, 'googlebusiness' => 1500, 'reddit' => 40000, 'telegram' => 4096];
}

/**
 * صياغة مختلفة لنفس المنشور بالقواعد (من غير AI): بنغير إيموجي الافتتاحية، ونلف ترتيب السطور اللي في النص
 * (السطر الأول والهاشتاجات بيفضلوا مكانهم)، ونرتب الهاشتاجات، ونضيف ختام قصير مختلف. المعلومات نفسها مابتتغيرش.
 */
function ps_vary_text(string $base, int $i, ?callable $fits = null, bool $end = true): string
{
    if ($i === 0) return $base;
    $ar = (bool)preg_match('/\p{Arabic}/u', $base);
    $lines = preg_split('/\R/u', trim($base));
    $tags = []; while ($lines && preg_match('/^(\s*#\S+\s*)+$/u', end($lines))) $tags = array_merge(preg_split('/\s+/', trim(array_pop($lines))), $tags);
    $first = array_shift($lines);
    $had = (bool)preg_match('/^\s*\p{So}/u', (string)$first); $emo = ['🔔', '📌', '✨', '📣', '💼', '⭐'];
    $first = preg_replace('/^[\p{So}\p{Sk}\x{FE0F}\x{200D}\s]+/u', '', (string)$first);
    if ($had) $first = $emo[($i - 1) % count($emo)] . ' ' . $first;
    $mid = array_values(array_filter($lines, function ($x) { return trim($x) !== ''; })); // ترتيب الأسطر يبقى كما كُتب: المعنى يتسلسل
    if (preg_match('~https?://|www\.|\d{7,}|راسل|تواصل|احجز|اتصل|اطلب|سجّ?ل|message us|contact|book|call|sign up~iu', $base)) $end = false; // في النص دعوة بالفعل
    if ($tags) { $r = $i % count($tags); $tags = array_merge(array_slice($tags, $r), array_slice($tags, 0, $r)); }
    $ends = $ar ? ['شارك المنشور مع من يحتاجه', 'راسلنا لأي استفسار', 'اكتب سؤالك في تعليق', 'احفظ المنشور لترجع إليه'] : ['Share this with someone who needs it', 'Message us with any questions', 'Ask your question in a comment', 'Save this post for later'];
    $mk = function (bool $e) use ($first, $mid, $ends, $tags, $i) { return implode("\n\n", array_filter([$first, implode("\n", $mid), $e ? $ends[($i - 1) % count($ends)] : '', implode(' ', $tags)], 'strlen')); };
    if ($end && (!$fits || $fits($mk(true)))) return mb_substr($mk(true), 0, 5000);
    return !$fits || $fits($mk(false)) ? mb_substr($mk(false), 0, 5000) : $base; // أطول من حد المنصة: يبقى النص كما كُتب
}
/** يناسب النص حدود كل هذه المنصات؟ */
function ps_fits(string $s, array $pfs): bool
{
    $lim = ps_text_limits();
    foreach ($pfs as $pf) { $pf = strtolower((string)$pf); if ($pf === 'x') $pf = 'twitter'; if (isset($lim[$pf]) && ($pf === 'twitter' && function_exists('cpl_x_len') ? cpl_x_len($s) : mb_strlen($s)) > $lim[$pf]) return false; }
    return true;
}
/** الموعد داخل وقت ممنوع حدده مدير المنشورات؟ من 22:00 إلى 02:00 تعبر منتصف الليل وتتبع يوم البداية */
function ps_blackout(DateTime $at): bool
{
    $d = clone $at; $d->setTimezone(new DateTimeZone(site_timezone())); $w = (int)$d->format('w'); $hm = $d->format('H:i');
    foreach ((array)json_decode((string)setting('ps_blackout_' . (int)ws('id'), '[]'), true) as $r) {
        $days = (array)($r['days'] ?? []); $f = (string)($r['from'] ?? ''); $t = (string)($r['to'] ?? '');
        if ($f < $t ? in_array($w, $days, true) && $hm >= $f && $hm < $t : $f > $t && ((in_array($w, $days, true) && $hm >= $f) || (in_array(($w + 6) % 7, $days, true) && $hm < $t))) return true;
    }
    return false;
}
/** موعد غدًا لإعادة نشر تلقائية: ساعة لم تُستعمل لغيرها، بأفضل الساعات أولًا ثم الأقرب إليها، وخارج الأوقات الممنوعة ما أمكن */
function ps_evergreen_slot(array $best): DateTime
{
    $day = new DateTime('tomorrow', new DateTimeZone(site_timezone())); $k = $day->format('Y-m-d'); $b0 = $best[0] ?? 11; $pick = null;
    $near = range(8, 22); usort($near, function ($a, $b) use ($b0) { return [abs($a - $b0), $a] <=> [abs($b - $b0), $b]; });
    $hours = array_values(array_unique(array_merge($best ?: [11], $near)));
    setting_json_edit('ps_ever_slot_' . (int)ws('id'), function (array $v) use ($k, $day, $hours, &$pick) {
        $used = ($v['d'] ?? '') === $k ? (array)($v['u'] ?? []) : []; $free = null;
        foreach ([0, 30, 15, 45] as $m) foreach ($hours as $h) { $x = sprintf('%02d:%02d', $h, $m); if (in_array($x, $used, true)) continue; $free = $free ?? $x; if (!ps_blackout((clone $day)->setTime($h, $m))) { $pick = $x; break 2; } }
        $pick = $pick ?? $free ?? sprintf('%02d:00', $hours[0]); $used[] = $pick;
        return ['d' => $k, 'u' => $used];
    });
    return $day->setTime((int)substr($pick, 0, 2), (int)substr($pick, 3, 2));
}

/** #34 حل مقترح لأشهر أسباب فشل النشر */
function ps_fail_hint(string $err): string
{
    $e = mb_strtolower($err);
    $map = [
        ['/token|expired|reauth|reconnect|permission|unauthori[sz]ed|access/', t('الحساب محتاج يتربط تاني: افتح "الحسابات المربوطة" ودوس إعادة ربط.')],
        ['/aspect|ratio|dimension|resolution|too small|width|height/', t('مقاس الصورة/الفيديو مش مناسب للمنصة. جرّب مربع 1080×1080 أو طولي 1080×1350.')],
        ['/duplicate|same content|already posted|identical/', t('المنصة رفضت نص متكرر. غيّر الصياغة (جرّب "صياغات سريعة" في التقويم).')],
        ['/rate|limit|too many|quota|429/', t('المنصة وقّفت الطلبات مؤقتًا. أعد المحاولة بعد ساعة أو وزّع المنشورات على مواعيد أبعد.')],
        ['/too long|character|length|exceed/', t('النص أطول من المسموح. اختصره أو استخدم "نسخة لكل منصة".')],
        ['/video|duration|codec|format|file type|unsupported/', t('صيغة أو مدة الفيديو مش مدعومة. استخدم MP4 وأقل من 60 ثانية للريلز.')],
        ['/media|image|upload|download|fetch/', t('الصورة مااتحملتش. ارفعها تاني من مكتبة الوسائط أو بجودة أقل من 8 ميجا.')],
        ['/link|url/', t('اللينك مرفوض أو مش شغال. اتأكد إنه بيفتح، أو حطه في أول كومنت.')],
    ];
    foreach ($map as $x) if (preg_match($x[0], $e)) return $x[1];
    return $err !== '' ? t('جرّب "إعادة المحاولة". لو اتكرر، افتح المنشور وعدّل المحتوى أو أعد ربط الحساب.') : '';
}

/** #19: كل منشور Evergreen جه ميعاده بيتعمل منه نسخة جديدة بصياغة مختلفة (بالقواعد) في أحسن ساعة، وبعدها الميعاد الجاي */
function ps_evergreen_tick(Zernio $z, int $max = 10): int
{
    $wid = (int)ws('id'); $n = 0;
    $st = db()->prepare('SELECT * FROM post_evergreen WHERE workspace_id = ? AND next_at <= ? ORDER BY next_at LIMIT ' . (int)$max);
    $st->execute([$wid, date('Y-m-d H:i:s')]);
    $best = null;
    foreach ($st->fetchAll() as $e) {
        // الموعد التالي يُحجز قبل الإنشاء: خطأ بعده لا ينشر نسخة إضافية كل يوم، ودورتان معًا لا تنشران مرتين
        $nx = date('Y-m-d H:i:s', time() + 86400 * max(1, (int)$e['every_days']));
        $cl = db()->prepare('UPDATE post_evergreen SET next_at = ? WHERE id = ? AND next_at = ?'); $cl->execute([$nx, (int)$e['id'], $e['next_at']]); if (!$cl->rowCount()) continue;
        $sent = false;
        try {
            $p = pub_get_post($z, (string)$e['post_id']);
            $pl = ps_platforms($p); if (!$pl) throw new ZernioException(t('المنشور ده مالوش حسابات.'));
            if ($best === null) $best = function_exists('best_slots_local') ? array_values(array_unique(array_map(function ($s) { return (int)$s['hour']; }, best_slots_local($z, 5)))) : [];
            $at = ps_evergreen_slot($best); $vn = (int)$e['runs'] + 1; $gen = [];
            // لكل حساب نصه الخاص بصياغة جديدة، ولا يُضاف ختام لم يكتبه أحد
            foreach ($pl as &$x) { if (trim((string)($x['customContent'] ?? '')) === '') { $gen[] = $x['platform']; continue; } $x['customContent'] = ps_vary_text((string)$x['customContent'], $vn, function ($s) use ($x) { return ps_fits($s, [$x['platform']]); }, false); } unset($x);
            $copy = ['content' => ps_vary_text((string)($p['content'] ?? ''), $vn, function ($s) use ($gen) { return ps_fits($s, $gen); }, false), 'platforms' => $pl, 'timezone' => site_timezone(), 'scheduledFor' => ps_utc($at)];
            if ($m = ps_media($p)) $copy['mediaItems'] = $m;
            $sent = true; ps_create($z, $copy);
            db()->prepare('UPDATE post_evergreen SET runs = runs + 1, last_error = NULL WHERE id = ?')->execute([(int)$e['id']]);
            log_activity('post.evergreen_run', (string)$e['post_id']); $n++;
        } catch (Throwable $ex) {
            db()->prepare('UPDATE post_evergreen SET last_error = ?, next_at = ? WHERE id = ?')->execute([mb_substr($ex->getMessage(), 0, 255), $sent && !ps_sure_fail($ex) ? $nx : date('Y-m-d H:i:s', time() + 86400), (int)$e['id']]); // ربما أُنشئت النسخة: ننتظر الدورة التالية
        }
    }
    return $n;
}

/** ميعاد جديد لمنشور مجدول/مسودة.
 *  Zernio ممكن يرد 200 من غير ما يغير الميعاد، فبنتأكد بقراءة المنشور تاني. الميعاد بيتبعت UTC صريح (Z) عشان مايتفهمش بتوقيت تاني. */
function ps_same_time(?string $got, DateTime $want): bool
{
    if (!$got) return false;
    try { return abs((new DateTime($got))->getTimestamp() - $want->getTimestamp()) < 90; } catch (Throwable $e) { return false; }
}
/** سجل تشخيص لمحاولات تغيير الميعاد (آخر 10) - عشان نعرف Zernio بيرد بإيه فعلًا */
function ps_diag_add(array $d): void
{
    $k = 'ps_diag_' . (int)ws('id');
    $all = (array)json_decode((string)setting($k, '[]'), true);
    array_unshift($all, $d + ['at' => gmdate('Y-m-d H:i:s') . 'Z']);
    save_setting($k, json_encode(array_slice($all, 0, 10), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}
function ps_diag_post(array $p): array
{
    $pl = array_map(function ($x) { return ['pf' => $x['platform'] ?? '', 'st' => $x['status'] ?? '', 'sch' => $x['scheduledFor'] ?? null]; }, (array)($p['platforms'] ?? []));
    $keys = array_values(array_intersect(array_keys($p), ['queuedFromProfile', 'queueId', 'queueSlot', 'isDraft', 'recycling', 'timezone', 'requiresApproval', 'approvalStatus']));
    $extra = []; foreach ($keys as $k) $extra[$k] = is_scalar($p[$k]) || $p[$k] === null ? $p[$k] : '…';
    return ['status' => $p['status'] ?? null, 'scheduledFor' => $p['scheduledFor'] ?? null, 'tz' => $p['timezone'] ?? null, 'platforms' => $pl] + $extra;
}
function ps_reschedule(Zernio $z, string $id, DateTime $dt): void
{
    $p = pub_get_post($z, $id);
    if (in_array((string)($p['status'] ?? ''), ['published', 'publishing'], true)) throw new ZernioException(t('نُشر المنشور بالفعل، فلا يمكن تغيير موعده.'));
    $diag = ['post' => $id, 'want' => ps_utc($dt), 'before' => ps_diag_post($p), 'tries' => []];
    $tries = [
        'full' => function () use ($p, $dt) { $x = ['content' => (string)($p['content'] ?? ''), 'platforms' => ps_platforms($p), 'timezone' => site_timezone(), 'scheduledFor' => ps_utc($dt)]; if ($m = ps_media($p)) $x['mediaItems'] = $m; return $x; },
        'time_only' => function () use ($dt) { return ['scheduledFor' => ps_utc($dt)]; },
        'time_local_tz' => function () use ($dt) { $l = clone $dt; $l->setTimezone(new DateTimeZone(site_timezone())); return ['scheduledFor' => $l->format('Y-m-d\TH:i:s'), 'timezone' => site_timezone()]; },
    ];
    // لو المنشور متربط بطابور، Zernio ممكن يرجّعه لميعاد الطابور - بنفصله عن الطابور في المحاولة الأخيرة
    if (!empty($p['queuedFromProfile']) || !empty($p['queueId'])) $tries['unqueue'] = function () use ($dt) { return ['scheduledFor' => ps_utc($dt), 'queuedFromProfile' => null, 'queueId' => null]; };
    foreach ($tries as $name => $mk) {
        $body = $mk(); $t = ['try' => $name, 'sent' => array_intersect_key($body, array_flip(['scheduledFor', 'timezone', 'queuedFromProfile', 'queueId'])) + ['fields' => array_keys($body)]];
        try {
            $r = pub_update_post($z, $id, $body);
            $t['resp'] = ['message' => $r['message'] ?? null, 'warnings' => $r['warnings'] ?? null, 'scheduledFor' => $r['post']['scheduledFor'] ?? null, 'status' => $r['post']['status'] ?? null];
        } catch (ZernioException $ex) { $t['error'] = mb_substr($ex->getMessage(), 0, 300); $diag['tries'][] = $t; $lost = !ps_sure_fail($ex) && (int)$ex->status >= 500 ? $ex : null; if (ps_sure_fail($ex) && ((int)$ex->status !== 400 || $name !== 'full')) break; continue; } // رفض مؤكد: لا نكرر الطلب. و400 قد يخص بقية حقول المنشور، فنجرّب الموعد وحده مرة
        // التأكيد دايمًا بقراءة المنشور من جديد، مش من رد التعديل
        $after = pub_get_post($z, $id); $t['after'] = ps_diag_post($after);
        $diag['tries'][] = $t;
        if (ps_same_time((string)($after['scheduledFor'] ?? ''), $dt)) { $diag['ok'] = $name; ps_diag_add($diag); return; }
    }
    $diag['ok'] = false; ps_diag_add($diag);
    $got = (string)($diag['tries'] ? (end($diag['tries'])['after']['scheduledFor'] ?? '') : '');
    $tz = new DateTimeZone(site_timezone()); $now = '-';
    if ($got) { try { $g = new DateTime($got); $g->setTimezone($tz); $now = $g->format('Y-m-d H:i'); } catch (Throwable $e) {} }
    $err = ''; foreach ($diag['tries'] as $t) if (!empty($t['error'])) { $err = $t['error']; break; }
    log_activity('post.reschedule_failed', $id);
    if (!empty($lost)) throw $lost; // انقطاع لا رفض: الرسالة من ps_err_w
    throw new ZernioException($err !== '' ? t('رفضت خدمة النشر تغيير الموعد: %s', pub_err_text($err)) : t('لم يتغير الموعد، وما زال المنشور مجدولًا في %s. حدّث الصفحة وحاول مرة أخرى، وإن تكرر ذلك فتواصل مع الدعم.', $now));
}
