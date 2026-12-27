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
/** مسودات تنتظر موافقة المدير [رقم المسودة => 1]: التصرف فيها يكون من صفحة الموافقات فقط */
function ps_pending(): array
{
    static $m = null; if ($m !== null) return $m; $m = [];
    try { $s = db()->prepare("SELECT draft_id FROM post_approvals WHERE workspace_id = ? AND status IN ('pending','approving') AND draft_id <> ''"); $s->execute([(int)ws('id')]); foreach ($s->fetchAll() as $r) $m[(string)$r['draft_id']] = 1; } catch (Throwable $e) {}
    return $m;
}
/** هل يظهر المنشور للعضو؟ المقيَّد بحسابات محددة يرى منشوراتها وحدها ($all: كل حسابات المنشور يجب أن تكون مسموحة) */
function ps_allowed(array $p, bool $all = false): bool
{
    static $al = false; if ($al === false) $al = acc_allowed();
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
    $r = $z->createPost($copy);
    return (string)($r['post']['_id'] ?? '');
}

/** قفل قصير باسم العملية حتى نهاية الطلب: طلبان في اللحظة نفسها لا ينفذانها مرتين. إن تعذّر القفل لا تُنفَّذ */
function ps_lock(string $key): bool
{
    try { $q = db()->prepare("SELECT GET_LOCK(CONCAT('ps_', ?), 0)"); $q->execute([substr(sha1((int)ws('id') . ':' . $key), 0, 40)]); return (int)$q->fetchColumn() === 1; } catch (Throwable $e) { error_log('ps_lock: ' . $e->getMessage()); return false; }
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
/** حدود طول النص المعروفة لكل منصة (للعدّاد والتنبيه في الصفحات) */
function ps_text_limits(): array
{
    return ['twitter' => 280, 'threads' => 500, 'bluesky' => 300, 'instagram' => 2200, 'tiktok' => 2200, 'linkedin' => 3000, 'facebook' => 63206, 'pinterest' => 500, 'youtube' => 5000, 'googlebusiness' => 1500, 'reddit' => 40000, 'telegram' => 4096];
}

/**
 * صياغة مختلفة لنفس المنشور بالقواعد (من غير AI): بنغير إيموجي الافتتاحية، ونلف ترتيب السطور اللي في النص
 * (السطر الأول والهاشتاجات بيفضلوا مكانهم)، ونرتب الهاشتاجات، ونضيف ختام قصير مختلف. المعلومات نفسها مابتتغيرش.
 */
function ps_vary_text(string $base, int $i): string
{
    if ($i === 0) return $base;
    $ar = (bool)preg_match('/\p{Arabic}/u', $base);
    $lines = preg_split('/\R/u', trim($base));
    $tags = []; while ($lines && preg_match('/^(\s*#\S+\s*)+$/u', end($lines))) $tags = array_merge(preg_split('/\s+/', trim(array_pop($lines))), $tags);
    $first = array_shift($lines);
    $emo = ['🔔', '📌', '✨', '🚀', '📣', '💼', '⭐', '🔥'];
    $first = preg_replace('/^[\p{So}\p{Sk}\x{FE0F}\x{200D}\s]+/u', '', (string)$first);
    $first = $emo[($i - 1) % count($emo)] . ' ' . $first;
    // نلف السطور اللي في النص (لو فيه سطور فاضية بنحافظ على الفقرات)
    $mid = array_values(array_filter($lines, function ($x) { return trim($x) !== ''; }));
    if (count($mid) > 2) { $r = $i % count($mid); $mid = array_merge(array_slice($mid, $r), array_slice($mid, 0, $r)); }
    if ($tags) { $r = $i % count($tags); $tags = array_merge(array_slice($tags, $r), array_slice($tags, 0, $r)); }
    $ends = $ar ? ['قدّم الآن ولا تفوّت الفرصة 👇', 'شارك المنشور مع من يحتاجه 🙌', 'كل التفاصيل في الأعلى ✅', 'راسلنا لأي استفسار 💬'] : ['Apply now 👇', 'Share this with someone who needs it 🙌', 'Full details above ✅', 'Message us with any questions 💬'];
    $out = $first . "\n\n" . implode("\n", $mid) . "\n\n" . $ends[($i - 1) % count($ends)];
    if ($tags) $out .= "\n\n" . implode(' ', $tags);
    return mb_substr($out, 0, 5000);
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
    $tz = new DateTimeZone(site_timezone());
    $hour = function_exists('best_slots_local') ? (int)((best_slots_local($z, 1)[0]['hour'] ?? 11)) : 11;
    foreach ($st->fetchAll() as $e) {
        try {
            $p = pub_get_post($z, (string)$e['post_id']);
            $pl = ps_platforms($p); if (!$pl) throw new ZernioException(t('المنشور ده مالوش حسابات.'));
            $at = new DateTime('tomorrow', $tz); $at->setTime($hour, 0);
            $copy = ['content' => ps_vary_text((string)($p['content'] ?? ''), (int)$e['runs'] + 1), 'platforms' => array_map(function ($x) { unset($x['customContent']); return $x; }, $pl), 'timezone' => site_timezone(), 'scheduledFor' => ps_utc($at)];
            if ($m = ps_media($p)) $copy['mediaItems'] = $m;
            $z->createPost($copy);
            db()->prepare('UPDATE post_evergreen SET runs = runs + 1, next_at = ?, last_error = NULL WHERE id = ?')->execute([date('Y-m-d H:i:s', time() + 86400 * max(1, (int)$e['every_days'])), (int)$e['id']]);
            log_activity('post.evergreen_run', (string)$e['post_id']); $n++;
        } catch (Throwable $ex) {
            db()->prepare('UPDATE post_evergreen SET last_error = ?, next_at = ? WHERE id = ?')->execute([mb_substr($ex->getMessage(), 0, 255), date('Y-m-d H:i:s', time() + 86400), (int)$e['id']]);
        }
    }
    return $n;
}
