<?php
/**
 * طلبات صفحة الرفع بالجملة (JSON): مواعيد الطابور، وفحص الأسطر وإنشاؤها على دفعات.
 * كل سطر يُنشأ على حسابات محددة مسموحة للعضو، وبحجز في bulk_dedup يمنع تكراره، ويمر بموافقة المدير إن كانت الشركة تشترطها.
 */
$bkOut = function (array $j) { header('Content-Type: application/json; charset=utf-8'); echo json_encode($j, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
$bkErrMsg = function (Throwable $e): string { return $e instanceof ZernioException ? pub_err_text($e->getMessage()) : ($e instanceof RuntimeException && !($e instanceof PDOException) ? $e->getMessage() : ps_err($e)); };
$bkAjax = is_string($_REQUEST['ajax'] ?? null) ? (string)$_REQUEST['ajax'] : '';

/* مواعيد الطابور القادمة (قراءة فقط) بتوقيت الشركة. إن أعادت خدمة النشر أقل من المطلوب أُكملت من المواعيد الأسبوعية بتوقيت الطابور نفسه */
if ($z && $bkAjax === 'qslots') {
    $n = max(1, min(5000, (int)($_GET['count'] ?? 10)));
    $qid = is_string($_GET['queue'] ?? null) ? (string)$_GET['queue'] : '';
    $tz = new DateTimeZone(site_timezone());
    try {
        $pid = current_profile_id($z);
        $q = null; foreach (pub_queues($z, $pid) as $qq) if ((string)$qq['_id'] === $qid) $q = $qq;
        if (!$q) throw new ZernioException(t('هذا الطابور غير موجود في شركتك، أو حُذف.'));
        if (isset($q['active']) && !$q['active']) throw new ZernioException(t('هذا الطابور متوقف. فعّله أولًا أو اختر غيره.'));
        $out = [];
        foreach (pub_queue_preview($z, $pid, $qid, min($n, 100)) as $x) { $v = is_array($x) ? ($x['scheduledFor'] ?? $x['time'] ?? $x['date'] ?? '') : $x; if (!$v) continue; try { $d = new DateTime((string)$v); $d->setTimezone($tz); $out[$d->format('Y-m-d H:i')] = $d->getTimestamp(); } catch (Throwable $e) {} }
        asort($out);
        $qz = (string)($q['timezone'] ?? ''); $qz = new DateTimeZone(in_array($qz, timezone_identifiers_list(), true) ? $qz : site_timezone());
        $weekly = [];
        foreach ((array)($q['slots'] ?? []) as $sl) if (preg_match('/^(\d{1,2}):(\d{2})/', (string)($sl['time'] ?? ''), $m)) $weekly[(int)$sl['dayOfWeek']][] = [(int)$m[1], (int)$m[2]];
        foreach ($weekly as &$wx) sort($wx); unset($wx);
        if ($weekly && count($out) < $n) {
            $from = max(time(), $out ? max($out) : 0) + 60;
            $day = (new DateTime('@' . $from))->setTimezone($qz)->setTime(0, 0);
            for ($i = 0; $i < 3700 && count($out) < $n; $i++, $day->modify('+1 day')) foreach ($weekly[(int)$day->format('w')] ?? [] as $w) {
                $c = (clone $day)->setTime($w[0], $w[1]); if ($c->getTimestamp() < $from || count($out) >= $n) continue;
                $out[(clone $c)->setTimezone($tz)->format('Y-m-d H:i')] = $c->getTimestamp();
            }
        }
        $bkOut(['ok' => true, 'times' => array_slice(array_keys($out), 0, $n), 'name' => (string)($q['name'] ?? '')]);
    } catch (Throwable $ex) { $bkOut(['ok' => false, 'error' => $bkErrMsg($ex)]); }
}

/* فحص الأسطر أو إنشاؤها: دفعة من 25 سطرًا على الأكثر */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $bkAjax === 'direct') {
    if (!$z) $bkOut(['ok' => false, 'error' => t('خدمة النشر غير مربوطة.')]);
    $dry = ($_POST['mode'] ?? 'check') !== 'create';
    if (!can('posts.create')) $bkOut(['ok' => false, 'error' => t('ليست لديك صلاحية لهذه العملية. اطلبها من مالك الشركة.')]);
    $rows = json_decode(is_string($_POST['rows'] ?? null) ? $_POST['rows'] : '', true);
    if (!is_array($rows) || !$rows) $bkOut(['ok' => false, 'error' => t('لم تصل أي أسطر. حدّث الصفحة وحاول مرة أخرى.')]);
    $rows = array_values($rows);
    if (count($rows) > 25) $bkOut(['ok' => false, 'error' => t('الدفعة الواحدة 25 سطرًا على الأكثر. حدّث الصفحة وحاول مرة أخرى.')]); // لا تُقص بصمت
    $needAp = setting('post_approval_' . (int)ws('id'), '0') === '1' && !can('posts.manage'); // تُنشأ مسودات تنتظر المدير
    $ttOk = !empty($_POST['tt_ok']); // إقرار تيك توك من المستخدم نفسه، لا قيمة ثابتة
    $wid = (int)ws('id'); $uid = (int)(current_user()['id'] ?? 0); $site = site_timezone(); $tz = new DateTimeZone($site); $utc = new DateTimeZone('UTC');
    @ignore_user_abort(true); @set_time_limit(120 + 12 * count($rows));

    // قائمة الحسابات تُحفظ 5 دقائق حتى لا يتعثر الرفع عند زحمة الطلبات، وقيود العضو تُطبَّق في كل دفعة من جديد
    $ack = 'bulk_acc_' . $wid; $all = null; $accErr = '';
    if (($_SESSION[$ack]['t'] ?? 0) > time() - 300) $all = $_SESSION[$ack]['d'];
    for ($att = 0; !$all && $att < 3; $att++) {
        Zernio::$lastStale = false;
        try { $l = $z->accounts(zernio_profile()); if (!Zernio::$lastStale) { $all = array_map(function ($a) { return ['_id' => (string)$a['_id'], 'platform' => strtolower((string)$a['platform']), 'on' => ($a['isActive'] ?? true) && ($a['enabled'] ?? true) !== false && empty($a['needsReconnection'])]; }, $l); $_SESSION[$ack] = ['t' => time(), 'd' => $all]; break; } }
        catch (Throwable $ex) { $accErr = $bkErrMsg($ex); if ($ex instanceof ZernioException && (int)$ex->status >= 400 && (int)$ex->status < 500 && (int)$ex->status !== 429) $bkOut(['ok' => false, 'error' => $accErr]); }
        if ($att < 2) sleep(1 + $att);
    }
    if ($all === null) $bkOut(['ok' => false, 'error' => $accErr ?: t('خدمة النشر مشغولة الآن.'), 'ratelimited' => true]);
    $byId = []; foreach (acc_filter($all) as $a) $byId[$a['_id']] = $a;
    $notify = !$dry && $needAp && ($_SESSION['bk_ap_n'] ?? 0) < time() - 600; if ($notify) $_SESSION['bk_ap_n'] = time();
    session_write_close(); // الرفع طويل: لا يوقف بقية صفحات المستخدم

    $boards = []; $board = function (string $aid) use ($z, &$boards) { if (!isset($boards[$aid])) { $b = pub_pinterest_boards($z, $aid); $boards[$aid] = (string)($b[0]['id'] ?? $b[0]['_id'] ?? ''); } return $boards[$aid]; };
    $local = function (string $v, DateTimeZone $z0) { $v = substr(str_replace('T', ' ', trim($v)), 0, 16); $d = DateTime::createFromFormat('!Y-m-d H:i', $v, $z0); return $d && $d->format('Y-m-d H:i') === $v ? $d : null; }; // 31/02 مرفوض، لا يُحوَّل ليوم آخر
    $meta = []; $toValidate = []; $pid = null; $now = new DateTime('now', $tz);
    foreach ($rows as $k => $r) {
        $errs = []; $r = is_array($r) ? $r : [];
        $g = function (string $c) use ($r) { return is_scalar($r[$c] ?? null) ? trim(str_replace("\r\n", "\n", (string)$r[$c])) : ''; };
        $tr = function (string $c) use ($g) { return (bool)preg_match('/^(true|1|yes|y|نعم|اه|أيوه|ايوه|ايوة|✓)$/iu', $g($c)); };
        $content = $g('post_content'); $title = $g('title');
        if (mb_strlen($content) > 10000) $errs[] = t('النص أطول من 10000 حرف.');
        $flags = array_values(array_filter(['publish_now', 'is_draft', 'use_queue'], $tr)); $st = $g('schedule_time');
        if (count($flags) > 1) $errs[] = t('اختر طريقة واحدة: نشر الآن أو مسودة أو طابور.');
        elseif ($flags === ['publish_now'] && $st !== '') $errs[] = t('السطر فيه موعد و«نشر الآن» معًا. أبقِ واحدًا منهما.');
        $intent = $flags[0] ?? 'schedule';
        // الأوقات: كل شيء يُحوَّل إلى توقيت الشركة
        $rz = $tz; if ($g('tz') !== '') { if (in_array($g('tz'), timezone_identifiers_list(), true)) $rz = new DateTimeZone($g('tz')); else $errs[] = t('المنطقة الزمنية غير صحيحة: %s. اكتبها مثل %s أو اتركها فارغة.', mb_substr($g('tz'), 0, 40), $site); }
        $payload = ['content' => $content, 'platforms' => [], 'timezone' => $site]; $whenKey = $intent;
        if ($intent === 'schedule') {
            $dt = $local($st, $rz);
            if ($st === '') $errs[] = t('اكتب موعدًا، أو اختر الطابور أو النشر الآن أو المسودة.');
            elseif (!$dt) $errs[] = t('الموعد غير صحيح. اكتبه مثل 2026-12-01 10:00.');
            elseif ($dt <= $now) $errs[] = t('هذا الموعد مضى.');
            else { $whenKey = (string)$dt->getTimestamp(); $payload['scheduledFor'] = (clone $dt)->setTimezone($tz)->format('Y-m-d\TH:i:s'); }
        }
        // الوسائط: النوع من المكتبة نفسها، ومن امتداد الرابط لغيرها
        $media = []; $fake = false; $rawMedia = array_values(array_filter(array_map('trim', explode('|', $g('media_urls'))), 'strlen'));
        foreach ($rawMedia as $u) {
            if (preg_match('/^lib:(\d+)$/i', $u, $m)) {
                $mr = media_get($wid, (int)$m[1]);
                if (!$mr || !empty($mr['deleted_at'])) { $errs[] = t('الملف %s غير موجود في مكتبة الوسائط.', $u); continue; }
                $mk = media_kind((string)$mr['mime']); if ($mk === 'audio') { $errs[] = t('الملفات الصوتية لا تُنشر.'); continue; }
                $url = (string)($mr['public_url'] ?? ''); if ($url === '' || media_temp_old($url, 6)) { $url = 'https://lib.invalid/' . (int)$m[1] . ($mk === 'video' ? '.mp4' : ($mk === 'doc' ? '.pdf' : '.jpg')); $fake = true; } // الفحص لا يرفع الملف للعامة
                $media[] = ['type' => $mk === 'doc' ? 'document' : ($mr['mime'] === 'image/gif' ? 'gif' : $mk), 'url' => $url, '_lib' => (int)$m[1]];
            } elseif (!preg_match('#^https?://[^\s/?\#]+\.[^\s]+$#i', $u)) $errs[] = t('رابط الصورة أو الفيديو يجب أن يبدأ بـ https://');
            else { $path = (string)parse_url($u, PHP_URL_PATH); $media[] = ['type' => preg_match('/\.(mp4|mov|webm|m4v)$/i', $path) ? 'video' : (preg_match('/\.pdf$/i', $path) ? 'document' : (preg_match('/\.gif$/i', $path) ? 'gif' : 'image')), 'url' => $u]; }
        }
        // الحسابات وإعدادات كل منصة
        $platforms = []; $names = [];
        foreach (array_unique(array_filter(array_map('trim', explode('|', $g('accounts'))), 'strlen')) as $aid) {
            $a = $byId[$aid] ?? null;
            if (!$a) { $errs[] = t('الحساب غير موجود أو غير مسموح لك: %s', mb_substr($aid, 0, 60)); continue; }
            if (!$a['on']) { $errs[] = t('حساب %s يحتاج إعادة ربط.', platform_label($a['platform'])); continue; }
            $pf = $a['platform']; $names[] = $pf; $it = ['platform' => $pf, 'accountId' => $aid]; $d = [];
            if (($c = $g('custom_content_' . $pf)) !== '') { if (mb_strlen($c) > 10000) $errs[] = t('النص أطول من 10000 حرف.'); $it['customContent'] = $c; }
            if (($ps = $g('schedule_time_' . $pf)) !== '') {
                $pd = $local($ps, $rz);
                if ($intent !== 'schedule') $errs[] = t('الموعد الخاص بـ %s يحتاج موعدًا أساسيًا للسطر.', platform_label($pf));
                elseif (!$pd) $errs[] = t('الموعد غير صحيح. اكتبه مثل 2026-12-01 10:00.');
                elseif ($pd <= $now) $errs[] = t('هذا الموعد مضى.');
                else $it['scheduledFor'] = ps_utc($pd);
            }
            if ($pf === 'youtube') $d = ['title' => mb_substr($title !== '' ? $title : trim((string)strtok($content, "\n")), 0, 100), 'visibility' => 'public', 'madeForKids' => false];
            elseif ($pf === 'tiktok') { if (!$ttOk && $intent !== 'is_draft') $errs[] = t('أكّد إقرار تيك توك أسفل الجدول قبل النشر عليه.'); $d = ['privacyLevel' => 'PUBLIC_TO_EVERYONE', 'allowComment' => true, 'allowDuet' => true, 'allowStitch' => true, 'contentPreviewConfirmed' => $ttOk, 'expressConsentGiven' => $ttOk]; }
            elseif ($pf === 'pinterest') { if ($title !== '') $d['title'] = mb_substr($title, 0, 100); try { $bid = $board($aid); if ($bid !== '') $d['boardId'] = $bid; else $errs[] = t('لا توجد لوحة في حساب بنترست. أنشئ لوحة أولًا.'); } catch (Throwable $e) { $errs[] = t('تعذّر جلب لوحات بنترست الآن. حاول بعد قليل.'); } }
            if ($d) $it['platformSpecificData'] = $d;
            $platforms[] = $it;
        }
        if (!$platforms && !$errs) $errs[] = t('اختر حسابًا واحدًا على الأقل.');
        if ($content === '' && !$media) $errs[] = t('اكتب نص المنشور أو أضف صورة.');
        if ($intent !== 'is_draft') foreach (mcp_post_media_errors(array_column($media, 'type'), array_values(array_unique($names))) as $e) $errs[] = $e;
        if ($intent === 'use_queue' && !$errs) { try { $pid = $pid ?? current_profile_id($z); pub_queue_use($z, $payload, $pid); } catch (Throwable $e) { $errs[] = $bkErrMsg($e); } }
        if ($intent === 'is_draft') $payload['isDraft'] = true;
        if ($intent === 'publish_now') $payload['publishNow'] = true;
        $payload['platforms'] = $platforms;
        // مفتاح منع التكرار من قيم السطر نفسها، لا من روابط أو أوقات تُحسب لحظة الإرسال
        $ids = array_column($platforms, 'accountId'); sort($ids); $cust = []; foreach ($platforms as $p) $cust[$p['accountId']] = [$p['customContent'] ?? '', $p['scheduledFor'] ?? '']; ksort($cust);
        $key = sha1(json_encode([$content, $title, $ids, $cust, $rawMedia, $whenKey, $needAp], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        $sig = null;
        if (!$errs && $intent !== 'is_draft') {
            $vp = ['content' => $content, 'platforms' => array_map(function ($p) { unset($p['scheduledFor']); return $p; }, $platforms)]; if ($media) $vp['mediaItems'] = array_map(function ($m) { unset($m['_lib']); return $m; }, $media);
            $sig = sha1(json_encode($vp, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)); $toValidate[$sig] = $vp;
        }
        $meta[$k] = ['errs' => array_values(array_unique($errs)), 'payload' => $payload, 'media' => $media, 'sig' => $sig, 'fake' => $fake, 'key' => $key, 'intent' => $intent, 'st' => $payload['scheduledFor'] ?? ''];
    }

    // فحص الأسطر المختلفة معًا على حدود المنصات
    $val = [];
    if ($toValidate) {
        $sigs = array_keys($toValidate);
        try { $vr = $z->validateBatch(array_values($toValidate)); } catch (Throwable $ex) { $vr = array_fill(0, count($sigs), ['__error' => $bkErrMsg($ex)]); }
        foreach ($sigs as $i => $sig) {
            $v = (array)($vr[$i] ?? []); $val[$sig] = ['e' => [], 'down' => false];
            if (isset($v['__error'])) $val[$sig] = ['e' => [t('تعذّر فحص السطر على حدود المنصات الآن: %s', pub_err_text((string)$v['__error']))], 'down' => true];
            else foreach ((array)($v['errors'] ?? []) as $ve) $val[$sig]['e'][] = ltrim((!empty($ve['platform']) ? platform_label((string)$ve['platform']) : '') . ': ' . pub_err_text((string)($ve['error'] ?? $ve['message'] ?? '')), ': ');
        }
    }

    $release = function (string $key) use ($wid) { try { db()->prepare("DELETE FROM bulk_dedup WHERE workspace_id = ? AND dkey = ? AND post_id = ''")->execute([$wid, $key]); } catch (Throwable $e) { error_log('bulk release: ' . $e->getMessage()); } };
    $mark = function (string $key, string $pidv) use ($wid) { try { db()->prepare('UPDATE bulk_dedup SET post_id = ? WHERE workspace_id = ? AND dkey = ?')->execute([mb_substr($pidv, 0, 64), $wid, $key]); } catch (Throwable $e) { error_log('bulk mark: ' . $e->getMessage()); } };
    /** يحجز السطر: ['new'] أنشئه، ['done', رقم] أُنشئ من قبل، ['wait'] قيد الإنشاء، ['check', وقت الحجز] انقطع سابقًا فابحث عنه أولًا */
    $claim = function (array $m) use ($wid, $z): array {
        $db = db();
        if ($m['intent'] !== 'schedule') $db->prepare("DELETE FROM bulk_dedup WHERE workspace_id = ? AND dkey = ? AND post_id <> '' AND created_at < NOW() - INTERVAL 6 HOUR")->execute([$wid, $m['key']]); // «الآن» بعد ساعات طلب جديد
        for ($i = 0; $i < 2; $i++) {
            $q = $db->prepare('INSERT IGNORE INTO bulk_dedup (workspace_id, dkey) VALUES (?, ?)'); $q->execute([$wid, $m['key']]); if ($q->rowCount() > 0) return ['new'];
            $q = $db->prepare('SELECT post_id, UNIX_TIMESTAMP(created_at) ts, TIMESTAMPDIFF(SECOND, created_at, NOW()) age FROM bulk_dedup WHERE workspace_id = ? AND dkey = ?'); $q->execute([$wid, $m['key']]); $r = $q->fetch();
            if (!$r) continue;
            if ((string)$r['post_id'] !== '') {
                if ((int)$r['age'] > 300) { // حُذف المنشور بعد رفعه؟ يُسمح برفعه من جديد
                    try { pub_get_post($z, (string)$r['post_id']); } catch (ZernioException $e) { if ((int)$e->status === 404) { $db->prepare('DELETE FROM bulk_dedup WHERE workspace_id = ? AND dkey = ? AND post_id = ?')->execute([$wid, $m['key'], (string)$r['post_id']]); continue; } }
                }
                return ['done', (string)$r['post_id']];
            }
            if ((int)$r['age'] < 180) return ['wait'];
            $q = $db->prepare("UPDATE bulk_dedup SET created_at = NOW() WHERE workspace_id = ? AND dkey = ? AND post_id = '' AND created_at < NOW() - INTERVAL 180 SECOND"); $q->execute([$wid, $m['key']]);
            return $q->rowCount() > 0 ? ['check', (int)$r['ts']] : ['wait'];
        }
        return ['wait'];
    };

    $res = []; $valid = 0; $busy = false; $logs = []; $apN = 0;
    foreach ($meta as $k => $m) {
        $row = ['rowIndex' => $k + 1, 'ok' => false, 'errors' => $m['errs']];
        if (!$row['errors'] && $m['sig'] !== null) {
            $v = $val[$m['sig']]; $row['errors'] = $v['e'];
            if ($m['fake']) $row['errors'] = array_values(array_filter($row['errors'], function ($e) { return !preg_match('/lib\.invalid|fetch|download|reach|accessible/i', $e); })); // رابط مؤقت لملف لم يُرفع بعد
            if ($v['down'] && !$dry) $row['retry'] = true; // لم يُنشأ شيء: الإعادة آمنة
        }
        if ($row['errors'] || $dry) { $row['ok'] = !$row['errors']; if ($row['ok']) $valid++; $res[] = $row; continue; }
        if ($busy) { $res[] = ['errors' => [t('خدمة النشر مشغولة الآن.')], 'retry' => true] + $row; continue; }
        try { $c = $claim($m); } catch (Throwable $e) { error_log('bulk claim: ' . $e->getMessage()); $res[] = ['errors' => [t('تعذّر تأمين السطر من التكرار، فلم يُنشأ. حاول بعد قليل.')]] + $row; continue; } // بلا حماية لا نُنشئ
        if ($c[0] === 'done') { $res[] = ['ok' => true, 'skipped' => true, 'createdPostId' => $c[1]] + $row; $valid++; continue; }
        if ($c[0] === 'wait') { $res[] = ['errors' => [t('السطر قيد الإنشاء من محاولة سابقة. نتأكد من نتيجته ثم نكمل.')], 'retry' => true] + $row; continue; }
        $sent = false;
        try {
            $pl = $m['payload'];
            foreach ($m['media'] as $mi) { if (isset($mi['_lib'])) $mi['url'] = media_public_url($z, $wid, $mi['_lib'], 'bulk'); unset($mi['_lib']); $pl['mediaItems'][] = $mi; }
            $send = $pl;
            if ($needAp && $m['intent'] !== 'is_draft') { unset($send['publishNow'], $send['scheduledFor'], $send['queuedFromProfile'], $send['queueId']); foreach ($send['platforms'] as &$sp) unset($sp['scheduledFor']); unset($sp); $send['isDraft'] = true; }
            elseif (!empty($send['publishNow']) && in_array('video', array_column($m['media'], 'type'), true)) { unset($send['publishNow']); $send['scheduledFor'] = (new DateTime('now +1 minute', $tz))->format('Y-m-d\TH:i:s'); } // الفيديو الفوري يعلّق الطلب: يُجدول بعد دقيقة
            if ($c[0] === 'check') {
                $lk = $send; if ($m['intent'] === 'publish_now') unset($lk['scheduledFor']);
                try { $kn = db()->prepare("SELECT post_id FROM bulk_dedup WHERE workspace_id = ? AND post_id <> '' AND created_at >= NOW() - INTERVAL 2 DAY"); $kn->execute([$wid]); $tw = ps_twin($z, $lk, $c[1] - 60, array_flip($kn->fetchAll(PDO::FETCH_COLUMN))); }
                catch (ZernioPartial $e) { $mark($m['key'], (string)($e->sent[0]['_id'] ?? '') ?: 'x'); $res[] = ['errors' => [$e->getMessage()]] + $row; continue; } // وصل بعضه: لا إعادة تلقائية
                catch (Throwable $e) { db()->prepare("UPDATE bulk_dedup SET created_at = FROM_UNIXTIME(?) WHERE workspace_id = ? AND dkey = ? AND post_id = ''")->execute([$c[1], $wid, $m['key']]); $res[] = ['errors' => [$bkErrMsg($e)], 'retry' => true] + $row; continue; }
                $npid = $tw ? (string)($tw['_id'] ?? '') : ''; if ($tw) $row['skipped'] = true;
            } else $tw = null;
            if (!$tw) { usleep(250000); $sent = true; $r = $z->createPost($send); if ($needAp && $m['intent'] !== 'is_draft') ZernioMulti::keepFirst($z, $r); $npid = (string)($r['post']['_id'] ?? $r['_id'] ?? ''); }
            if ($needAp && $m['intent'] !== 'is_draft') {
                $has = db()->prepare('SELECT 1 FROM post_approvals WHERE workspace_id = ? AND draft_id = ? LIMIT 1'); $has->execute([$wid, $npid]);
                if (!$has->fetchColumn()) {
                    try { db()->prepare('INSERT INTO post_approvals (workspace_id, user_id, draft_id, payload, extra, want) VALUES (?, ?, ?, ?, ?, ?)')->execute([$wid, $uid ?: null, $npid, json_encode($pl, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), '[]', $m['intent'] === 'publish_now' ? 'now' : ($m['intent'] === 'use_queue' ? 'queue' : $m['st'])]); }
                    catch (Throwable $e) { error_log('bulk approval: ' . $e->getMessage()); try { $z->deletePost($npid); $release($m['key']); } catch (Throwable $e2) { $mark($m['key'], $npid); } $res[] = ['errors' => [t('تعذّر إرسال السطر للموافقة، فلم يُحفظ. حاول مرة أخرى.')]] + $row; continue; }
                }
                $apN++; $row['approval'] = true;
            }
            $mark($m['key'], $npid !== '' ? $npid : 'x');
            $row['ok'] = true; $row['createdPostId'] = $npid; $valid++;
            $mo = ['publish_now' => 'now', 'is_draft' => 'draft', 'use_queue' => 'queue', 'schedule' => 'schedule'][$m['intent']];
            $lg = &$logs[$mo]; $lg = $lg ?? ['n' => 0, 'plat' => [], 'text' => $m['payload']['content']]; $lg['n']++; foreach ($m['payload']['platforms'] as $p) $lg['plat'][$p['platform']] = 1; unset($lg);
        } catch (Throwable $ex) {
            $code = $ex instanceof ZernioException ? (int)$ex->status : -1;
            if ($ex instanceof ZernioPartial && $ex->split) { $mark($m['key'], (string)($ex->sent[0]['_id'] ?? '') ?: 'x'); $row['errors'] = [$ex->getMessage()]; } // مقسّم على أكثر من اتصال: يراجعه المستخدم ولا يُعاد تلقائيًّا
            elseif (!$sent || ps_sure_fail($ex)) { $release($m['key']); $row['errors'] = [$bkErrMsg($ex)]; if ($code === 429) { $busy = true; $row['retry'] = true; } }
            else { $row['errors'] = [t('لم يصل رد مؤكد من خدمة النشر. نتأكد من السطر قبل أي إعادة حتى لا يتكرر.')]; $row['retry'] = true; if (!$ex instanceof ZernioException) error_log('bulk create: ' . $ex->getMessage()); } // الحجز يبقى، والمحاولة التالية تبحث عن المنشور أولًا
        }
        $res[] = $row;
    }
    foreach ($logs as $mo => $lg) log_activity($needAp && $mo !== 'draft' ? 'post.approval_request' : 'post.bulk_direct', json_encode(['v' => 2, 'mode' => $mo, 'x' => $lg['n'], 'plat' => array_keys($lg['plat']), 'text' => mb_substr(trim(preg_replace('/\s+/u', ' ', $lg['text'])), 0, 160)], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    if ($apN && $notify) { try { foreach (ws_approvers() as $u) crm_notify($u, null, 'approval', t('منشورات من الرفع بالجملة تنتظر موافقتك من %s', (string)(current_user()['name'] ?? ''))); } catch (Throwable $e) { error_log('bulk notify: ' . $e->getMessage()); } }
    $bkOut(['ok' => true, 'data' => ['total' => count($rows), 'valid' => $valid, 'invalid' => count($rows) - $valid, 'results' => $res]]);
}
