<?php
$err = null;
$z = zernio_or_null($err);
$fxd = getenv('UI_FIXTURES');
if ($fxd && is_file($fxd . '/inbox_fake_z.php')) $z = require $fxd . '/inbox_fake_z.php'; // اختبارات بس

$folder = msg_in($_GET, 'folder', 'inbox');
if (!in_array($folder, ['inbox', 'requests', 'comments'], true)) $folder = 'inbox';
$status = msg_in($_GET, 'status', 'active');
if (!in_array($status, ['active', 'archived'], true) || $folder !== 'inbox') $status = 'active';
$platform = $folder === 'comments' ? '' : msg_in($_GET, 'platform');
$acctFilter = msg_in($_GET, 'acct');
$q = $folder === 'inbox' ? mb_substr(trim(msg_in($_GET, 'q')), 0, 200) : ''; // البحث في الوارد وحده
$convId = msg_in($_GET, 'c');
$accId = msg_in($_GET, 'a');
$postId = msg_in($_GET, 'post');
$cursor = msg_in($_GET, 'cursor');

$msgPlatforms = ['facebook', 'instagram', 'twitter', 'bluesky', 'reddit', 'telegram', 'whatsapp', 'imessage', 'sms'];
if ($platform !== '' && !in_array($platform, $msgPlatforms, true)) $platform = '';
$accAllowed = acc_allowed(); // null = كل الحسابات
if ($acctFilter !== '' && !acc_ok($acctFilter)) $acctFilter = '';
$accDenied = $accId !== '' && !(conv_ok($z, $convId, $accId) && post_ok($z, $postId, $accId));
// عضو مقيد بحساب واحد: نطلب حسابه مباشرة فتأتي الصفحات كاملة
$acctQ = $acctFilter !== '' ? $acctFilter : ($accAllowed !== null && count($accAllowed) === 1 ? $accAllowed[0] : null);

// Filters kept on every link
$base = array_filter(['folder' => $folder !== 'inbox' ? $folder : null, 'status' => $status !== 'active' ? $status : null, 'platform' => $platform, 'acct' => $acctFilter, 'q' => $q], function ($v) { return $v !== null && $v !== ''; });
$scan = $folder === 'inbox' && $q === '' && msg_in($_GET, 'scan') === '1' ? ['unread' => msg_in($_GET, 'su') === '1', 'mine' => msg_in($_GET, 'sm') === '1', 'state' => isset(conv_states()[msg_in($_GET, 'ss')]) ? msg_in($_GET, 'ss') : ''] : null; // تصفية المحادثات الأقدم
if ($scan && !array_filter($scan)) $scan = null;
$scanQ = $scan ? array_filter(['scan' => '1', 'su' => $scan['unread'] ? '1' : '', 'sm' => $scan['mine'] ? '1' : '', 'ss' => $scan['state']]) : [];
$here = $base + $scanQ + ($cursor !== '' ? ['cursor' => $cursor] : []); // نفس صفحة القائمة: فتح محادثة قديمة لا يعيد القائمة لأولها

// صورة من المحادثة عن طريق السيرفر، عشان المتصفح يقدر يقرا النص اللي فيها (OCR)
// فيسبوك وغيره مش بيسمحوا للمتصفح يقرا صورهم مباشرة. مسموح بس لسيرفرات صور المنصات، وصور بس، وحد 8 ميجا.
if (isset($_GET['img_proxy'])) {
    $u = msg_in($_GET, 'img_proxy');
    $host = strtolower((string)parse_url($u, PHP_URL_HOST));
    $okHost = (bool)preg_match('/(^|\.)(fbcdn\.net|fbsbx\.com|cdninstagram\.com|whatsapp\.net|twimg\.com|licdn\.com|telegram\.org|zernio\.com)$/', $host);
    if (parse_url($u, PHP_URL_SCHEME) !== 'https' || !$okHost || !can('inbox.reply')) { http_response_code(403); exit; }
    session_write_close(); // تحميل الصورة لا يوقف باقي صفحات المستخدم
    $ch = net_curl_init($u);
    $buf = '';
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => false, CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 20, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_WRITEFUNCTION => function ($c, $d) use (&$buf) { $buf .= $d; return strlen($buf) > 8 * 1048576 ? 0 : strlen($d); }]);
    $okx = curl_exec($ch) !== false;
    $code = $okx ? (int)curl_getinfo($ch, CURLINFO_HTTP_CODE) : 599; // اتقطع (أكبر من 8MB أو خطأ): مانبعتش صورة ناقصة
    curl_close($ch);
    $f = new finfo(FILEINFO_MIME_TYPE);
    $mime = $buf !== '' ? (string)$f->buffer($buf) : '';
    if ($code >= 400 || !in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) { http_response_code(404); exit; }
    header("Content-Security-Policy: sandbox; default-src 'none'");
    header('Content-Type: ' . $mime);
    header('Cache-Control: private, max-age=600');
    header('X-Content-Type-Options: nosniff');
    exit($buf);
}

// رسائل أقدم من المئة الظاهرة: صفحة واحدة في كل ضغطة
if (isset($_GET['older']) && $z && $convId !== '' && !$accDenied) {
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); session_write_close();
    try {
        $m = $z->messages($convId, $accId, msg_in($_GET, 'older')); $cv = ip_conversation($z, $convId, $accId) ?: null;
        ob_start(); ib_messages((array)($m['messages'] ?? []), (string)($cv['platform'] ?? ''), true, $cv);
        exit(json_encode(['html' => clean_links(ob_get_clean()), 'next' => !empty($m['pagination']['hasMore']) ? (string)($m['pagination']['nextCursor'] ?? '') : ''], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    } catch (Throwable $ex) { http_response_code(502); exit(json_encode(['error' => msg_err($ex)], JSON_UNESCAPED_UNICODE)); }
}

$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$postAct = $isPost ? msg_in($_POST, 'action') : '';
// أدوات الفريق: إسناد، حالة، ملاحظات، ردود محفوظة
if ($isPost && (strpos($postAct, 'team_') === 0 || strpos($postAct, 'reply_') === 0)) team_post($postAct, $z);

// إجراءات جماعية وحملات الرسائل (JSON): على المحادثات اللي المستخدم حددها
if ($isPost && in_array($postAct, ['bulk', 'camp_create', 'camp_status', 'camp_ctl', 'camp_tick'], true)) {
    header('Content-Type: application/json; charset=utf-8');
    $J = function (array $d, int $c = 200) { http_response_code($c); exit(json_encode($d, JSON_UNESCAPED_UNICODE)); };
    if (!$z && $postAct !== 'camp_status' && $postAct !== 'camp_ctl') $J(['error' => $err ?: t('اربط حسابات التواصل أولًا.')], 422);
    if (!can('inbox.reply') && !can('inbox.manage')) $J(['error' => t('ليست لديك صلاحية فتح هذه الصفحة. اطلبها من مالك الشركة.')], 403);
    $wid = (int)ws('id');
    $act = $postAct;
    // العناصر: "conv|account" (حسابات العضو المسموحة فقط)
    $items = [];
    foreach ((array)($_POST['items'] ?? []) as $raw) {
        if (!is_scalar($raw)) continue;
        [$cv, $ac] = array_pad(explode('|', (string)$raw, 2), 2, '');
        if (preg_match('/^[\w.:@-]{1,120}$/', $cv) && preg_match('/^[\w.:@-]{1,120}$/', $ac) && acc_ok($ac)) $items[$cv] = $ac;
    }
    if ($act === 'bulk') {
        $op = msg_in($_POST, 'op');
        if (!in_array($op, ['classify', 'read', 'archive', 'unarchive'], true)) $J(['error' => t('طلب غير صحيح.')], 400);
        if (!$items) $J(['error' => t('حدد محادثة واحدة على الأقل.')], 422);
        if (count($items) > 50) $J(['error' => t('الحد الأقصى 50 محادثة في الطلب الواحد.')], 422); // الواجهة تقسم الأكبر على دفعات
        foreach ($items as $cv => $ac) if (!conv_ok($z, (string)$cv, $ac)) unset($items[$cv]);
        if (!$items) $J(['error' => t('هذا الحساب غير متاح لك.')], 403);
        session_write_close();
        if ($op === 'classify') {
            if (!ai_connection() || !can('ai.use') || !ai_feature_on('classify_btn')) $J(['error' => t('هذه الميزة متوقفة في الشركة. يمكن تفعيلها من إعدادات الذكاء الاصطناعي.')], 403);
            try { $n = ai_classify_conversations($wid, 50, array_map('strval', array_keys($items)), true); } catch (Throwable $e) { $J(['error' => msg_err($e)], 502); }
            $J(['ok' => true, 'done' => $n, 'failed' => max(0, count($items) - $n), 'why' => $n < count($items) ? t('المحادثات القديمة أو التي بلا نص لا تُحلَّل.') : '']);
        }
        @set_time_limit(120);
        $ok = 0; $fail = 0; $why = '';
        foreach ($items as $cv => $ac) {
            $cv = (string)$cv;
            try {
                if ($op === 'read') msg_mark_read($z, $cv, $ac);
                else ip_set_status($z, $cv, $ac, $op === 'archive' ? 'archived' : 'active');
                $ok++;
            } catch (Throwable $e) { $fail++; if ($why === '') $why = msg_err($e); }
        }
        if ($ok && $op !== 'read') log_activity('inbox.bulk', $op . ' ' . $ok);
        $J(['ok' => true, 'done' => $ok, 'failed' => $fail, 'why' => $why]);
    }
    if ($act === 'camp_create') {
        if (!can('inbox.reply')) $J(['error' => t('ليست لديك صلاحية فتح هذه الصفحة. اطلبها من مالك الشركة.')], 403);
        $message = trim(msg_in($_POST, 'message'));
        if (mb_strlen($message) < 2) $J(['error' => t('اكتب نص الرسالة.')], 422);
        if (mb_strlen($message) > 2000) $J(['error' => t('نص الرسالة أطول من %s حرف.', 2000)], 422);
        $mode = msg_in($_POST, 'mode', 'selected') === 'all' ? 'all' : 'selected';
        $busyC = msg_in($_POST, 'overlap') === '1' ? [] : camp_busy_convs($wid); $busyN = 0; // من ينتظر رسالة من حملة أخرى لا تصله اثنتان إلا بطلب صريح
        if ($mode === 'selected' && !$items) $J(['error' => t('حدد محادثة واحدة على الأقل.')], 422);
        $dry = !empty($_POST['dry']);
        $limit = max(0, min(1000, (int)($_POST['limit'] ?? 0)));
        $rate = (int)($_POST['per_minute'] ?? 20); if (!in_array($rate, [10, 20, 40], true)) $rate = 20;
        $only24 = !empty($_POST['only24']);
        $skipBad = !empty($_POST['skip_bad']);
        // «كل المحادثات» = كل ما يطابق فلاتر الصفحة، لا المحادثات كلها رغم الفلترة
        $fPlat = $mode === 'all' && in_array(msg_in($_POST, 'platform'), $msgPlatforms, true) ? msg_in($_POST, 'platform') : null;
        $fAcct = $mode === 'all' && msg_in($_POST, 'acct') !== '' && acc_ok(msg_in($_POST, 'acct')) ? msg_in($_POST, 'acct') : null;
        $fStat = $mode === 'all' && msg_in($_POST, 'status') === 'archived' ? 'archived' : 'active';
        if (!$dry) {
            // قفل للشركة حتى ينتهي الإنشاء: طلبان في اللحظة نفسها لا ينشئان حملتين. ونص أُرسل خلال 24 ساعة يُسأل عنه أولًا
            if (!ps_lock('camp_create')) $J(['error' => t('تُنشأ حملة أخرى الآن. انتظر لحظات ثم راجع «الحملات».')], 409);
            $st = db()->prepare("SELECT id, name, total, created_at > UTC_TIMESTAMP() - INTERVAL 2 MINUTE AS hot FROM msg_campaigns WHERE workspace_id = ? AND message = ? AND created_at > UTC_TIMESTAMP() - INTERVAL 1 DAY ORDER BY id DESC LIMIT 1");
            $st->execute([$wid, $message]);
            if (($tw = $st->fetch()) && (int)$tw['id'] > (int)($_POST['again'] ?? 0)) $J(['error' => $tw['hot'] ? t('بدأت حملة بالنص نفسه قبل لحظات. تابعها من زر «الحملات».') : t('أُنشئت حملة بالنص نفسه خلال آخر 24 ساعة.'), 'twin' => (int)$tw['id'], 'ask' => t('أُنشئت حملة بالنص نفسه خلال آخر 24 ساعة: «%s» إلى %s عميل. إنشاء حملة أخرى قد يوصل الرسالة إلى العميل مرتين. هل تنشئها؟', (string)$tw['name'], (int)$tw['total'])], 409);
        }
        // كل المحادثات: بنجيبها صفحة صفحة (حد أقصى 1000)
        $rows = [];
        $cursorC = null; $pages = 0; $errC = null; $total = count($items);
        @set_time_limit(120);
        try {
            do {
                $res = $z->conversations(array_filter(['limit' => 100, 'cursor' => $cursorC, 'profileId' => zernio_profile(), 'status' => $fStat, 'platform' => $fPlat, 'accountId' => $fAcct]));
                foreach ($res['data'] ?? [] as $c) if (acc_ok((string)($c['accountId'] ?? ''))) $rows[(string)$c['id']] = $c;
                $cursorC = $res['pagination']['nextCursor'] ?? null; $pages++;
            } while ($cursorC && $pages < 10 && ($mode === 'all' || count(array_intersect_key($rows, $items)) < $total));
        } catch (Throwable $e) { $errC = $e; }
        if ($errC && ($mode === 'all' || !$rows)) $J(['error' => msg_err($errC)], 502);
        $more = $mode === 'all' && $cursorC;
        if ($mode !== 'all') $rows = array_intersect_key($rows, $items);
        $labels = $skipBad ? ai_labels($wid) : [];
        $isBad = function (string $cid) use ($labels): bool { $lb = $labels[$cid] ?? null; return $lb && (in_array($lb['sentiment'], ['angry', 'upset'], true) || in_array($lb['category'], ['complaint', 'spam'], true)); };
        $list = []; $skipped = 0; $plats = null; $names = (array)(json_decode(msg_in($_POST, 'names'), true) ?: []);
        foreach ($rows as $cid => $c) {
            $cid = (string)$cid;
            if ($limit && count($list) >= $limit) break;
            $ac = (string)($c['accountId'] ?? ($items[$cid] ?? ''));
            if ($ac === '') continue;
            if (isset($busyC[$cid])) { $busyN++; continue; }
            $last = strtotime((string)($c['lastMessageAt'] ?? $c['updatedTime'] ?? '')) ?: 0;
            if (($only24 && $last < time() - 86400) || $isBad($cid)) { $skipped++; continue; } // فحص أولي؛ والفحص الدقيق لرسالة العميل لحظة الإرسال
            if (($c['platform'] ?? '') === 'whatsapp' && camp_opted_out($c)) { $skipped++; continue; } // ألغى الاشتراك في الرسائل الجماعية
            $lm = $c['lastMessage'] ?? ''; $lm = is_array($lm) ? (string)($lm['text'] ?? '') : (string)$lm;
            $list[] = [$cid, $ac, (string)($c['participantName'] ?? ''), (string)($c['platform'] ?? ''), mb_substr($lm, 0, 380)];
        }
        // المحددين اللي مش في أول صفحات القائمة: نضيفهم من غير معلومات إضافية (نافذة 24 ساعة تُفحص لحظة الإرسال)
        if ($mode !== 'all') foreach ($items as $cid => $ac) {
            if (isset($rows[$cid]) || ($limit && count($list) >= $limit)) continue;
            if (isset($busyC[$cid])) { $busyN++; continue; }
            if ($isBad((string)$cid) || acc_allowed() !== null) { $skipped++; continue; } // العضو المقيّد: ما لم نره في حساباته لا يدخل
            // خارج ما قرأناه: الاسم مما ظهر في الصفحة، والمنصة من الحساب نفسه حتى يُطبق حد طولها
            if ($plats === null) { $plats = []; try { foreach ($z->allAccounts(zernio_profile()) as $x) $plats[(string)($x['_id'] ?? '')] = (string)($x['platform'] ?? ''); } catch (Throwable $e) { $J(['error' => msg_err($e)], 502); } }
            $nm = $names[$cid] ?? ''; $list[] = [(string)$cid, $ac, is_scalar($nm) ? mb_substr(trim((string)$nm), 0, 190) : '', $plats[$ac] ?? '', ''];
        }
        $short = [];
        foreach ($list as $it) if ($it[3] !== '' && mb_strlen($message) > msg_limit($it[3])) $short[$it[3]] = platform_label($it[3]) . ' (' . msg_limit($it[3]) . ')';
        if ($short) $J(['error' => t('نص الرسالة أطول من المسموح في: %s.', implode('، ', $short))], 422);
        if (!$list && $busyN) $J(['error' => t('كل المختارين (%s) ينتظرون رسالة من حملة أخرى لم تنتهِ. انتظر انتهاءها، أو ألغِ استبعادهم من خيارات الحملة.', $busyN)], 422);
        if (!$list) $J(['error' => t('لا توجد محادثات تنطبق عليها الشروط (استُبعدت %s).', $skipped)], 422);
        if ($dry) $J(['ok' => true, 'dry' => true, 'total' => count($list), 'skipped' => $skipped, 'busy' => $busyN, 'more' => (bool)$more]);
        try { $id = camp_create($wid, mb_substr(trim(msg_in($_POST, 'name')), 0, 160) ?: t('حملة %s', fmt_date(gmdate('c'), 'd/m h:i A')), $message, $list, !empty($_POST['personalize']) && ai_connection() && can('ai.use'), $rate, $only24); }
        catch (Throwable $e) { $J(['error' => msg_err($e)], 500); }
        $J(['ok' => true, 'id' => $id, 'total' => count($list), 'skipped' => $skipped + $busyN]);
    }
    if ($act === 'camp_ctl') {
        if (!can('inbox.reply')) $J(['error' => t('ليست لديك صلاحية.')], 403);
        $c = camp_get($wid, (int)($_POST['id'] ?? 0));
        if (!$c) $J(['error' => t('الحملة غير موجودة.')], 404);
        if (!can('inbox.manage') && !is_ws_owner() && (int)($c['user_id'] ?? 0) !== (int)(current_user()['id'] ?? 0)) $J(['error' => t('لا يمكنك التحكم في حملة أنشأها زميل.')], 403);
        $op = msg_in($_POST, 'op');
        if ($op === 'items') $J(['ok' => true, 'items' => camp_missed((int)$c['id'])]);
        if ($op === 'again') { // المرفوضة صراحةً وحدها: لم تصل، فإعادتها لا تكرر رسالة
            if ($c['status'] === 'cancelled') $J(['error' => t('الحملة ملغاة.')], 409);
            $st = db()->prepare("UPDATE msg_campaign_items SET status = 'queued', error = '', sent_at = NULL WHERE campaign_id = ? AND " . CAMP_REFUSED); $st->execute([$c['id']]);
            if (!($n = $st->rowCount())) $J(['error' => t('لا توجد رسائل مرفوضة يمكن إعادتها.')], 409);
            db()->prepare("UPDATE msg_campaigns SET failed = GREATEST(0, CAST(failed AS SIGNED) - ?), status = 'running', finished_at = NULL, resumed_at = UTC_TIMESTAMP(), pause_why = NULL WHERE id = ?")->execute([$n, $c['id']]);
            log_activity('campaign.retry', $c['name'] . ' (' . $n . ')'); $J(['ok' => true, 'n' => $n]);
        }
        if ($op === 'retry') { // غير المؤكدة: بقرار المستخدم وحده، ونبحث عن كل رسالة في محادثتها قبل إعادتها
            $st = db()->prepare("UPDATE msg_campaign_items SET status = 'queued', error = CONCAT('retry:', COALESCE(sent_at, UTC_TIMESTAMP())), sent_at = NULL WHERE campaign_id = ? AND status = 'unsure'"); $st->execute([$c['id']]);
            if (!($n = $st->rowCount())) $J(['error' => t('لا توجد رسائل غير مؤكدة في هذه الحملة.')], 409);
            db()->prepare("UPDATE msg_campaigns SET status = 'running', finished_at = NULL, resumed_at = UTC_TIMESTAMP(), pause_why = NULL WHERE id = ? AND status IN ('running','paused','done')")->execute([$c['id']]);
            log_activity('campaign.retry', $c['name'] . ' (' . $n . ')'); $J(['ok' => true, 'n' => $n]);
        }
        $flow = ['pause' => ['paused', ['running']], 'resume' => ['running', ['paused']], 'cancel' => ['cancelled', ['running', 'paused']]][$op] ?? null;
        if (!$flow) $J(['error' => t('طلب غير صحيح.')], 400);
        $st = db()->prepare("UPDATE msg_campaigns SET status = ?" . ($op === 'cancel' ? ", finished_at = UTC_TIMESTAMP()" : '') . ($op === 'resume' ? ', resumed_at = UTC_TIMESTAMP(), pause_why = NULL' : '') . " WHERE id = ? AND status IN ('" . implode("','", $flow[1]) . "')");
        $st->execute([$flow[0], $c['id']]);
        if (!$st->rowCount()) $J(['error' => t('تغيّرت حالة الحملة. حدّث القائمة ثم حاول مرة أخرى.')], 409);
        if ($op === 'cancel') db()->prepare("UPDATE msg_campaign_items SET status = 'cancelled' WHERE campaign_id = ? AND status = 'queued'")->execute([$c['id']]);
        log_activity('campaign.' . $op, (string)$c['name']);
        $J(['ok' => true]);
    }
    // الصفحة وهي مفتوحة بتبعت دفعة صغيرة كل شوية، عشان الحملة تمشي حتى لو مفيش cron
    if ($act === 'camp_tick') { session_write_close(); try { camp_tick($wid, 4); } catch (Throwable $e) { error_log('camp_tick: ' . $e->getMessage()); } }
    $J(['ok' => true, 'campaigns' => array_map('camp_public', camp_list($wid, 8, acc_allowed()))]);
}

if ($isPost && !$z) { flash('error', $err ?: t('اربط حسابات التواصل أولًا.')); redirect(url('inbox', $here)); }
if ($isPost) {
    $action = $postAct !== '' ? $postAct : 'send';
    $msgId = msg_in($_POST, 'message_id');
    $back = url('inbox', $here + ['c' => $convId, 'a' => $accId]);
    if ($accDenied) { flash('error', t('هذا الحساب غير متاح لك.')); redirect(url('inbox', $base)); }
    try {
        if ($action === 'private_reply') {
            $commentId = msg_in($_POST, 'comment_id');
            $text = trim(msg_in($_POST, 'message'));
            $back = url('inbox', $here + ['post' => $postId, 'a' => $accId]);
            if ($postId === '' || $commentId === '' || $accId === '') {
                flash('error', t('بيانات التعليق ناقصة.'));
            } elseif ($text === '') {
                flash('error', t('اكتب الرسالة الأول.'));
            } elseif (mb_strlen($text) > 1000) {
                flash('error', t('نص الرسالة أطول من %s حرف.', 1000));
            } else {
                $rs = sess_free(function () use ($z, $postId, $commentId, $accId, $text) { return mo_send('pr:' . $commentId . ':' . md5($text), function () use ($z, $postId, $commentId, $accId, $text) { ip_private_reply($z, $postId, $commentId, $accId, $text); }); });
                if ($rs === 'ok') log_activity('inbox.private_reply', $commentId);
                if ($rs === 'busy') flash('info', t('تُرسل هذه الرسالة الآن. انتظر لحظات ثم راجع المحادثة.'));
                elseif ($rs === 'unsure') flash('error', t('لم يصلنا تأكيد من المنصة، وربما وصلت الرسالة. راجع المحادثة قبل إعادة الإرسال.'));
                else flash('success', $rs === 'dup' ? t('أُرسلت هذه الرسالة الخاصة من قبل، فلم تُرسل مرة أخرى.') : t('أُرسلت رسالة خاصة إلى صاحب التعليق.'));
            }
            redirect($back);
        }
        if ($accId === '') {
            flash('error', t('اختار حساب الأول.'));
            redirect($back);
        }
        if ($action === 'label_create') {
            $name = mb_substr(trim(msg_in($_POST, 'label_name')), 0, 100);
            if ($name === '') {
                flash('error', t('اكتب اسم التصنيف.'));
            } elseif (in_array(mb_strtolower($name), array_map(function ($l) { return mb_strtolower(trim((string)($l['name'] ?? ''))); }, ip_labels($z, $accId)), true)) {
                flash('error', t('يوجد تصنيف بهذا الاسم.'));
            } else {
                ip_create_label($z, $accId, $name);
                log_activity('inbox.label_create', $name);
                flash('success', t('تم إنشاء التصنيف.'));
            }
            redirect($back);
        }
        if ($action === 'label_delete') {
            $labelId = msg_in($_POST, 'label_id');
            if (!can('inbox.manage')) {
                flash('error', t('حذف التصنيف يتطلب صلاحية إدارة الرسائل.'));
            } elseif (preg_match('/^\d+$/', $labelId)) {
                ip_delete_label($z, $accId, $labelId);
                log_activity('inbox.label_delete', $labelId);
                flash('success', t('تم حذف التصنيف.'));
            } else {
                flash('error', t('طلب غير صحيح.'));
            }
            redirect($back);
        }
        if ($convId === '') { flash('error', t('اختر محادثة أولًا.')); redirect($back); }

        switch ($action) {
            case 'send':
                $text = trim(msg_in($_POST, 'message'));
                $sid = preg_replace('/\W/', '', msg_in($_POST, 'sid')); // رقم الإرسال: إعادة المحاولة بعد انقطاع الشبكة لا ترسل الرسالة مرتين
                $attachUrl = null;
                $attachType = null;
                $att = media_lib_file('attachment') ?: ($_FILES['attachment'] ?? null);
                $upErr = is_array($att) && empty($att['lib']) ? (int)($att['error'] ?? 0) : 0;
                $lim = msg_limit(msg_in($_POST, 'platform'));
                // المفتاح من المحادثة ورقم الإرسال والمحتوى: تعديل النص رسالة جديدة، وإعادة النص نفسه ليست كذلك
                $mk = 'in:' . $convId . ':' . $sid . ':' . md5($text . '|' . (is_array($att) ? ($att['lib_id'] ?? (is_file((string)($att['tmp_name'] ?? '')) ? md5_file($att['tmp_name']) : '')) : ''));
                if ($upErr && $upErr !== UPLOAD_ERR_NO_FILE) { flash('error', $upErr === UPLOAD_ERR_INI_SIZE || $upErr === UPLOAD_ERR_FORM_SIZE ? t('الملف أكبر من الحجم المسموح.') : t('لم يكتمل رفع الملف. حاول مرة أخرى.')); break; }
                if (mb_strlen($text) > $lim) { flash('error', t('نص الرسالة أطول من %s حرف.', $lim)); break; }
                if (media_is_file($att)) {
                    if (empty($att['lib']) && (int)filesize($att['tmp_name']) > 25 * 1048576) { flash('error', t('الملف أكبر من الحجم المسموح.')); break; }
                    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($att['tmp_name']);
                    $name = preg_replace('/[^\w.\-]+/u', '_', basename($att['name']));
                    $attachUrl = !empty($att['lib']) ? media_public_url($z, (int)ws('id'), (int)$att['lib_id'], 'message', $convId) : sess_free(function () use ($z, $att, $name, $mime) { return $z->uploadFile($att['tmp_name'], $name, $mime); });
                    $capAtt = empty($att['lib']) ? $att : null; // يتحفظ في المكتبة بعد ما الإرسال ينجح بس
                    $attachType = strpos($mime, 'image/') === 0 ? 'image' : (strpos($mime, 'video/') === 0 ? 'video' : (strpos($mime, 'audio/') === 0 ? 'audio' : 'file'));
                }
                if ($text === '' && !$attachUrl) {
                    flash('error', t('اكتب رسالة الأول.'));
                } else {
                    $snd = function () use ($z, $convId, $accId, $text, $attachUrl, $attachType) { $z->sendMessage($convId, $accId, $text, $attachUrl, $attachType); };
                    // الجلسة مفتوحة لبقية الصفحات أثناء الإرسال، فتُسجَّل الرسالة باسم مرسلها قبله: رسالته التالية لا تُحسب رد زميل
                    $seen = msg_in($_POST, 'seen'); $mine = (int)($_SESSION['mo_fly'][$convId] ?? 0) > time() - 40;
                    mo_own_mark($convId, $text); $_SESSION['mo_fly'] = [$convId => time()] + array_filter((array)($_SESSION['mo_fly'] ?? []), function ($t) { return $t > time() - 40; });
                    $rs = sess_free(function () use ($z, $convId, $accId, $text, $snd, $sid, $mk, $seen, $mine) {
                        // قفل للمحادثة: لا يرد اثنان في اللحظة نفسها، ورسالتا العضو نفسه تخرجان بالترتيب
                        for ($i = 0; !($lk = ps_lock('conv:' . $convId)) && $mine && $i < 75; $i++) usleep(200000);
                        if (!$lk) return 'lock';
                        // ثم فحص ما خرج بعد فتح الصفحة، وتعذّر الفحص لا يمنع الإرسال
                        if (ctype_digit($seen)) {
                            try { if (mo_other_since($convId, mo_out_list($z, $convId, $accId), (int)$seen, $text)) return 'other'; } catch (Throwable $e) { error_log('inbox seen: ' . $e->getMessage()); }
                        }
                        return $sid === '' ? (mo_try($mk . bin2hex(random_bytes(6)), $snd) ? 'ok' : 'unsure') : mo_send($mk, $snd, 86400, function (int $s) use ($z, $convId, $accId, $text) { return mo_msg_twin($z, $convId, $accId, $text, $s); });
                    });
                    unset($_SESSION['mo_fly'][$convId]);
                    if ($rs === 'lock') { flash('error', t('يُرسل زميل ردًا إلى هذا العميل الآن. انتظر لحظات، ثم راجع رده قبل الإرسال.')); $back .= '#bottom'; break; }
                    if ($rs === 'other') { flash('error', t('أُرسل رد آخر إلى هذا العميل بعد أن فتحت المحادثة، فلم تُرسل رسالتك. راجعه، ثم اضغط «إرسال» مرة أخرى إن أردت.')); $back .= '#bottom'; break; }
                    if ($rs === 'busy') { flash('info', t('تُرسل هذه الرسالة الآن. انتظر لحظات ثم راجع المحادثة.')); $back .= '#bottom'; break; }
                    if ($rs === 'unsure') { log_activity('inbox.reply_unsure', $convId); flash('error', t('لم يصلنا تأكيد من المنصة، وربما وصلت الرسالة. راجع المحادثة قبل إعادة الإرسال.')); $back .= '#bottom'; break; }
                    if ($rs === 'dup') { $back .= '#bottom'; break; }
                    log_activity('inbox.reply', $convId); if (function_exists('wq_replied')) wq_replied((int)ws('id'), $convId);
                    try { acr_sug_forget((int)ws('id'), 'dm', $convId); } catch (Throwable $e) { error_log('inbox sug: ' . $e->getMessage()); }
                    // الرسالة وصلت: أي خطأ بعد هذه النقطة لا يظهر للمستخدم كفشل إرسال
                    try {
                        if (function_exists('ai_human_mark')) ai_human_mark((int)ws('id'), 'c:' . $convId);
                        if ($text !== '' && function_exists('ai_learn_human')) ai_learn_human((int)ws('id'), 'c:' . $convId, $text);
                        if (!empty($capAtt)) media_capture($capAtt['tmp_name'], (string)$capAtt['name'], t('الرسائل'));
                    } catch (Throwable $e) { error_log('inbox after send: ' . $e->getMessage()); }
                }
                $back .= '#bottom';
                break;
            case 'accept':
                $text = trim(msg_in($_POST, 'message'));
                if ($text === '') {
                    flash('error', t('يجب أن تكتب ردًّا لقبول الطلب.'));
                } elseif (mb_strlen($text) > msg_limit('facebook')) {
                    flash('error', t('نص الرسالة أطول من %s حرف.', msg_limit('facebook')));
                } else {
                    $rs = sess_free(function () use ($z, $convId, $accId, $text) { return mo_send('ac:' . $convId, function () use ($z, $convId, $accId, $text) { ip_accept_request($z, $convId, $accId, $text); }, 600, function (int $s) use ($z, $convId, $accId, $text) { return mo_msg_twin($z, $convId, $accId, $text, $s); }); });
                    if ($rs === 'busy') { flash('info', t('تُرسل هذه الرسالة الآن. انتظر لحظات ثم راجع المحادثة.')); break; }
                    if ($rs === 'unsure') { flash('error', t('لم يصلنا تأكيد من المنصة، وربما وصلت الرسالة. راجع المحادثة قبل إعادة الإرسال.')); break; }
                    if ($rs === 'dup') { flash('info', t('قُبل هذا الطلب من قبل، فلم يُرسل رد آخر.')); $back = url('inbox', ['c' => $convId, 'a' => $accId]); break; }
                    if (function_exists('ai_human_mark')) ai_human_mark((int)ws('id'), 'c:' . $convId);
                    log_activity('inbox.accept', $convId);
                    log_activity('inbox.reply', $convId);
                    flash('success', t('تم قبول الطلب والمحادثة اتنقلت للوارد.'));
                    $back = url('inbox', ['c' => $convId, 'a' => $accId]);
                }
                break;
            case 'archive':
            case 'unarchive':
                ip_set_status($z, $convId, $accId, $action === 'archive' ? 'archived' : 'active');
                log_activity('inbox.' . $action, $convId);
                flash('success', $action === 'archive' ? t('المحادثة اتأرشفت.') : t('المحادثة رجعت للنشطة.'));
                $back = url('inbox', $here);
                break;
            case 'delete_conv':
                if (!can('inbox.manage')) {
                    flash('error', t('حذف المحادثة يتطلب صلاحية إدارة الرسائل.'));
                } else {
                    ip_delete_conversation($z, $convId, $accId);
                    // الملاحظات والإسناد جزء من المحادثة: تُحذف معها
                    foreach (['conv_notes', 'conv_meta'] as $tb) db()->prepare("DELETE FROM $tb WHERE workspace_id = ? AND conv_id = ?")->execute([(int)ws('id'), $convId]);
                    log_activity('inbox.delete', $convId);
                    flash('success', t('تم حذف المحادثة.'));
                    $back = url('inbox', $here);
                }
                break;
            case 'react':
                $emoji = msg_in($_POST, 'emoji');
                if ($msgId === '' || !in_array($emoji, ['👍', '❤️', '😂', '😮', '😢', '🙏'], true)) { flash('error', t('طلب غير صحيح.')); break; }
                try {
                    ip_react($z, $convId, $msgId, $accId, $emoji);
                } catch (ZernioException $rx) {
                    // التفاعلات مش متاحة على كل الأرقام (زي الرقم التجريبي) أو بعد 24 ساعة من آخر رسالة على فيسبوك وانستجرام
                    flash('error', $rx->status === 404
                        ? t('التفاعل غير متاح في هذه المحادثة. إن كان هذا الرقم التجريبي، فالتفاعلات تعمل على رقمك الحقيقي فقط.')
                        : t('ماقدرناش نضيف التفاعل: %s', msg_err($rx)));
                }
                break;
            case 'unreact':
                if ($msgId !== '') ip_unreact($z, $convId, $msgId, $accId);
                break;
            case 'edit_msg':
                if (!can('inbox.manage')) { flash('error', t('تعديل الرسائل يتطلب صلاحية إدارة الرسائل.')); break; }
                $text = trim(msg_in($_POST, 'text'));
                if ($msgId === '' || $text === '') { flash('error', t('اكتب نص الرسالة.')); break; }
                if (mb_strlen($text) > 4096) { flash('error', t('نص الرسالة أطول من %s حرف.', 4096)); break; }
                ip_edit_message($z, $convId, $msgId, $accId, $text);
                log_activity('inbox.edit_message', $msgId);
                flash('success', t('تم تعديل الرسالة.'));
                break;
            case 'delete_msg':
                if (!can('inbox.manage')) { flash('error', t('حذف الرسائل يتطلب صلاحية إدارة الرسائل.')); break; }
                if ($msgId !== '') {
                    ip_delete_message($z, $convId, $msgId, $accId);
                    log_activity('inbox.delete_message', $msgId);
                    flash('success', t('تم حذف الرسالة.'));
                }
                break;
            case 'label_add':
            case 'label_remove':
                $labelId = msg_in($_POST, 'label_id');
                if (!preg_match('/^\d+$/', $labelId)) { flash('error', t('طلب غير صحيح.')); break; }
                if ($action === 'label_add') ip_add_conv_label($z, $convId, $accId, $labelId);
                else ip_remove_conv_label($z, $convId, $accId, $labelId);
                log_activity('inbox.' . $action, $convId);
                break;
            default:
                flash('error', t('طلب غير صحيح.'));
        }
    } catch (Throwable $ex) {
        flash('error', msg_err($ex));
    }
    redirect($back);
}

$accounts = []; $olderCur = ''; $optOut = false;
$convs = [];
$next = null;
$messages = [];
$current = null;
$apiError = null;     // القائمة لم تُحمَّل
$threadError = null;  // المحادثة أو تعليقات المنشور لم تُحمَّل (القائمة تبقى ظاهرة)
$pageLabels = null;   // null = not loaded / not supported
$convLabels = [];
$labelError = null;
$posts = [];
$comments = [];
$currentPost = null;
if ($accDenied && $convId !== '' && acc_allowed() === null) $GLOBALS['ibx_away'] = away_find($z, $accId); // محادثة شركة أخرى للعضو نفسه: لا تُحمَّل
if ($accDenied && empty($GLOBALS['ibx_away'])) { flash('error', t('هذا الحساب غير متاح لك.')); redirect(url('inbox', $base)); }
if ($z) {
    try {
        $accounts = acc_filter(ip_accounts($z));
        if ($folder === 'comments') {
            $r = $z->commentedPosts(['limit' => 30, 'cursor' => $cursor ?: null, 'profileId' => zernio_profile(), 'accountId' => $acctQ]);
            foreach ($r['data'] ?? [] as $p) {
                if (!in_array($p['platform'] ?? '', ['facebook', 'instagram'], true) || !acc_ok((string)($p['accountId'] ?? ''))) continue;
                $posts[] = $p;
                if ((string)$p['id'] === $postId) $currentPost = $p;
            }
        } elseif (mb_strlen($q) >= 2) {
            $r = ip_search_conversations($z, ['query' => $q, 'profileId' => zernio_profile(), 'platform' => $platform ?: null, 'accountId' => $acctQ, 'limit' => 30, 'cursor' => $cursor ?: null]);
            foreach ($r['data'] ?? [] as $row) {
                $c = $row['conversation'] ?? [];
                if (empty($c['id'])) continue;
                $c['updatedTime'] = $c['lastMessageAt'] ?? null;
                $c['matchCount'] = $row['matchCount'] ?? 0;
                $c['matchSnippet'] = $row['matches'][0]['message'] ?? $row['matches'][0]['text'] ?? null;
                $convs[] = $c;
            }
        } else {
            $f = ['limit' => 30, 'cursor' => $cursor ?: null, 'profileId' => zernio_profile(), 'folder' => $folder, 'platform' => $platform ?: null, 'accountId' => $acctQ];
            if ($folder === 'inbox') $f['status'] = $status;
            if ($scan) { // النتيجة محفوظة 5 دقائق: التحديث التلقائي وفتح محادثة لا يعيدان القراءة كلها
                $sk = md5(json_encode([(int)ws('id'), $f, $scan])); $sv = $_SESSION['ib_scan'] ?? null;
                if (is_array($sv) && $sv['k'] === $sk && $sv['t'] > time() - 300) $r = $sv['r'];
                else { $sp = sess_pause(); try { $r = ip_scan($z, $f, $scan, (int)ws('id'), (int)(current_user()['id'] ?? 0)); } finally { sess_resume($sp); } $_SESSION['ib_scan'] = ['k' => $sk, 't' => time(), 'r' => $r]; }
            } else {
                $r = ip_conversations($z, $f);
                // عضو مقيّد بأكثر من حساب: الخدمة لا تصفّي بحسابين، فنتابع حتى تكتمل صفحته
                if ($accAllowed !== null && $acctQ === null) {
                    $got = []; for ($pi = 0; $pi < 8; $pi++) {
                        foreach ($r['data'] ?? [] as $c) if (acc_ok((string)($c['accountId'] ?? ''))) $got[] = $c;
                        $nc = !empty($r['pagination']['hasMore']) ? ($r['pagination']['nextCursor'] ?? null) : null;
                        if (count($got) >= 30 || !$nc || $pi === 7) break;
                        $r = ip_conversations($z, ['cursor' => $nc] + $f);
                    }
                    $r['data'] = $got;
                }
            }
            $convs = $r['data'] ?? [];
        }
        $next = ($r['pagination']['hasMore'] ?? false) ? ($r['pagination']['nextCursor'] ?? null) : null;
        $convs = array_values(array_filter($convs, function ($c) { return !empty($c['id']) && acc_ok((string)($c['accountId'] ?? '')); }));
        acc_owns_mark('c', array_column($convs, 'accountId', 'id'));
    } catch (Throwable $ex) {
        $apiError = msg_err($ex);
    }
    try {
        if ($folder === 'comments') {
            if ($postId !== '' && $accId !== '' && !$accDenied) $comments = $z->comments($postId, $accId)['comments'] ?? [];
        } elseif ($convId !== '' && $accId !== '' && !$accDenied) {
            foreach ($convs as $c) if ((string)$c['id'] === $convId) $current = $c;
            if (!$current) $current = ip_conversation($z, $convId, $accId) ?: null;
            if (($current['platform'] ?? '') === 'facebook') { // الرسائل والتصنيفات معًا لا واحدًا بعد الآخر
                $cp = '/v1/inbox/conversations/' . rawurlencode($convId);
                $z->prefetch([[$cp . '/messages', Zernio::messagesQuery($accId)], ['/v1/inbox/labels', ['accountId' => $accId]], [$cp . '/labels', ['accountId' => $accId]]]);
            }
            $m = $z->messages($convId, $accId);
            $messages = $m['messages'] ?? [];
            $olderCur = !empty($m['pagination']['hasMore']) ? (string)($m['pagination']['nextCursor'] ?? '') : '';
            if (($current['platform'] ?? '') === 'whatsapp') { try { $optOut = camp_opted_out($current); } catch (Throwable $t) {} }
            // التحميل المسبق من المتصفح لا يعلّم المحادثة مقروءة
            $prefetch = stripos((string)($_SERVER['HTTP_SEC_PURPOSE'] ?? $_SERVER['HTTP_PURPOSE'] ?? ''), 'prefetch') !== false;
            if ($current && !empty($current['unreadCount']) && !$prefetch) {
                // بعد وصول الصفحة إلى المتصفح: فتح المحادثة لا ينتظر هذا الطلب
                register_shutdown_function(function () use ($z, $convId, $accId) {
                    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
                    if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request(); elseif (function_exists('litespeed_finish_request')) @litespeed_finish_request();
                    $z->markRead($convId, $accId);
                });
                $current['unreadCount'] = 0;
                foreach ($convs as &$cx) if ((string)$cx['id'] === $convId) $cx['unreadCount'] = 0; unset($cx);
            }
            if (($current['platform'] ?? '') === 'facebook') {
                try { $pageLabels = ip_labels($z, $accId); $convLabels = ip_conversation_labels($z, $convId, $accId); }
                catch (Throwable $ex) { $labelError = msg_err($ex); }
            }
        }
    } catch (Throwable $ex) {
        if ((int)($ex->status ?? 0) === 404 && !$current) $GLOBALS['ibx_away'] = away_find($z, $accId);
        $threadError = $ex instanceof ZernioException && (int)($ex->status ?? 0) === 404 ? t('هذه المحادثة لم تعد موجودة على المنصة.') : msg_err($ex);
    }
}

/** رابط مرفق آمن للعرض (https/http فقط) */
function ip_safe_url($u): string
{
    return is_string($u) && preg_match('#^https?://#i', $u) ? $u : '';
}

function ip_private_reply_block(array $c, string $postId, string $accId, bool $isReply = false, string $action = ''): void
{
    $from = $c['from'] ?? [];
    $mine = !empty($from['isOwner']);
    $ts = strtotime((string)($c['createdTime'] ?? '')) ?: 0; $late = $ts && $ts < time() - 7 * 86400;
    ?>
    <div class="flex gap-3 <?= $isReply ? 'ms-12 mt-3' : '' ?>">
      <?= avatar($from['picture'] ?? null, $from['name'] ?? $from['username'] ?? '', 'w-9 h-9') ?>
      <div class="flex-1 min-w-0">
        <div class="rounded-2xl px-4 py-2 inline-block max-w-full <?= $mine ? 'bg-brand-50' : 'bg-ink-100' ?>">
          <div class="text-xs font-bold"><?= e($from['name'] ?? $from['username'] ?? t('مستخدم')) ?><?= $mine ? ' ' . e(t('(أنت)')) : '' ?></div>
          <p class="text-sm whitespace-pre-line break-words" dir="auto"><?= e($c['message'] ?? '') ?></p>
        </div>
        <div class="text-xs text-ink-500 mt-1 ps-2"><?= e(fmt_date($c['createdTime'] ?? null, 'd/m h:i A')) ?></div>
        <?php if (!$mine && !empty($c['id']) && $late): ?>
          <p class="mt-1 ps-2 text-xs text-ink-500"><?= e(t('مرّ أكثر من 7 أيام على التعليق، فلا يمكن إرسال رسالة خاصة.')) ?></p>
        <?php elseif (!$mine && !empty($c['id'])): ?>
          <details class="mt-1 ps-2">
            <summary class="text-xs font-semibold text-brand-700 cursor-pointer"><?= e(t('رد برسالة خاصة')) ?></summary>
            <form method="post" action="<?= e($action !== '' ? $action : url('inbox', ['folder' => 'comments', 'post' => $postId, 'a' => $accId])) ?>" class="flex gap-2 mt-2 items-end">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="private_reply">
              <input type="hidden" name="comment_id" value="<?= e($c['id']) ?>">
              <textarea data-saved-replies data-ai="comment_to_dm,polish_reply" name="message" rows="2" required maxlength="1000" dir="auto" aria-label="<?= e(t('رد برسالة خاصة')) ?>" class="input flex-1 text-sm" placeholder="<?= e(t('الرسالة هتوصل له في الخاص (مرة واحدة لكل تعليق، خلال 7 أيام)')) ?>"></textarea>
              <button class="btn-primary"><?= e(t('إرسال')) ?></button>
            </form>
          </details>
        <?php endif; ?>
        <?php foreach ($c['replies'] ?? [] as $r) ip_private_reply_block($r, $postId, $accId, true, $action); ?>
      </div>
    </div>
    <?php
}

/** رسائل المحادثة: للصفحة ولزر «رسائل أقدم». data-h بصمة الرسالة، فيُبدَّل المتغيّر وحده عند التحديث */
function ib_messages(array $messages, string $plat, bool $isSandboxConv, ?array $conv): void
{
    $tz = new DateTimeZone(site_timezone()); $dToday = (new DateTime('now', $tz))->format('Y-m-d'); $dYest = (new DateTime('yesterday', $tz))->format('Y-m-d');
    $who = trim((string)($conv['participantName'] ?? '')) ?: t('العميل'); $lastDay = null; ?>
            <?php foreach ($messages as $m): $out = ($m['direction'] ?? '') === 'outgoing'; $mid = (string)($m['id'] ?? '');
                $day = fmt_date($m['createdAt'] ?? null, 'Y-m-d');
                if ($day !== $lastDay): $lastDay = $day;
                    $label = $day === $dToday ? t('اليوم') : ($day === $dYest ? t('أمس') : fmt_date($m['createdAt'] ?? null, 'd/m/Y')); ?>
              <div class="flex justify-center my-2" data-day="<?= e($day) ?>" data-h="<?= e($label) ?>"><span class="text-[11px] text-ink-500 bg-white border border-ink-200 rounded-full px-3 py-0.5"><?= e($label) ?></span></div>
            <?php endif; ?>
              <div class="flex <?= $out ? 'justify-start' : 'justify-end' ?>" data-who="<?= $out ? 'agent' : 'customer' ?>" data-mid="<?= e($mid) ?>" data-h="<?= substr(md5((string)json_encode($m)), 0, 10) ?>">
                <div class="max-w-[80%] group">
                  <div class="px-4 py-2.5 text-sm shadow-sm <?= $out ? 'rounded-2xl rounded-ss-md bg-gradient-to-br from-brand-600 to-brand-700 text-[#fff]' : 'rounded-2xl rounded-se-md bg-white border border-ink-200 text-ink-800' ?>">
                    <span class="sr-only"><?= e($out ? t('أنت') : $who) ?>:</span>
                    <?php if (!empty($m['isDeleted'])): ?><em class="opacity-70"><?= e(t('رسالة محذوفة')) ?></em>
                    <?php else: ?>
                      <?php if (($m['message'] ?? '') !== ''): ?><p class="whitespace-pre-line break-words" dir="auto"><?= e($m['message']) ?></p>
                      <?php elseif (empty($m['attachments'])): ?><p class="italic opacity-60"><?= e(t('(رسالة بلا نص، مثل ملصق أو تفاعل)')) ?></p><?php endif; ?>
                      <?php $atL = ['video' => t('فيديو'), 'audio' => t('رسالة صوتية'), 'file' => t('ملف'), 'image' => t('صورة'), 'sticker' => t('ملصق')];
                      foreach ($m['attachments'] ?? [] as $att): $u = ip_safe_url($att['url'] ?? $att['payload']['url'] ?? ''); if ($u === '') continue; $at = (string)($att['type'] ?? ''); ?>
                        <?php if ($at === 'image' || $at === 'sticker'): ?><span class="relative inline-block mt-2"><a href="<?= e($u) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= e(t('افتح الصورة بالحجم الكامل')) ?>"><img src="<?= e($u) ?>" class="rounded-lg max-h-60" loading="lazy" referrerpolicy="no-referrer" alt="<?= e($out ? t('صورة مرسلة') : t('صورة من العميل')) ?>"></a><?php if ($at === 'image'): ?><button type="button" data-ocr="<?= e($u) ?>" class="mbx-tool absolute top-1.5 end-1.5 inline-flex items-center gap-1 rounded-lg bg-black/70 text-[#fff] text-[11px] px-2 py-1" title="<?= e(t('نسخ النص من الصورة (من غير ذكاء اصطناعي)')) ?>"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M4 7V4h3M17 4h3v3M20 17v3h-3M7 20H4v-3M8 9h8M8 12h8M8 15h5"/></svg><?= e(t('نسخ النص')) ?></button><?php endif; ?></span>
                        <?php elseif ($at === 'audio'): ?><audio controls preload="none" src="<?= e($u) ?>" class="mt-2 max-w-full" aria-label="<?= e($atL['audio']) ?>"></audio>
                        <?php elseif ($at === 'video'): ?><video controls preload="none" src="<?= e($u) ?>" class="mt-2 rounded-lg max-h-60 max-w-full" aria-label="<?= e($atL['video']) ?>"></video>
                        <?php else: ?><a href="<?= e($u) ?>" target="_blank" rel="noopener noreferrer" class="underline block mt-1"><?= e(t('مرفق (%s)', $atL[$at] ?? t('ملف'))) ?></a><?php endif; ?>
                      <?php endforeach; ?>
                    <?php endif; ?>
                    <div class="text-[11px] mt-1 <?= $out ? 'text-[#fff]' : 'text-ink-500' ?>"><?= e(fmt_date($m['createdAt'] ?? null, 'h:i A')) ?><?php if (!empty($m['isEdited'])): ?> · <?= e(t('معدّلة')) ?><?php endif; ?><?php if ($out && in_array(strtolower((string)($m['status'] ?? $m['deliveryStatus'] ?? '')), ['failed', 'error', 'undelivered'], true)): ?> · <b><?= e(t('لم تصل')) ?></b><?php endif; ?></div>
                  </div>
                  <?php if (!empty($m['reactions'])): ?>
                    <div class="flex gap-1 mt-1 text-sm">
                      <?php foreach ($m['reactions'] as $rx): ?>
                        <?php if (!empty($rx['fromMe'])): ?>
                          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="unreact"><input type="hidden" name="message_id" value="<?= e($mid) ?>"><button class="bg-brand-50 border border-brand-200 rounded-full px-1.5" title="<?= e(t('شيل التفاعل')) ?>" aria-label="<?= e(t('شيل التفاعل')) ?>"><?= e($rx['emoji'] ?? '') ?></button></form>
                        <?php else: ?><span class="bg-white border border-ink-200 rounded-full px-1.5"><?= e($rx['emoji'] ?? '') ?></span><?php endif; ?>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                  <?php if ($mid !== '' && empty($m['isDeleted'])): ?>
                    <div class="flex flex-wrap items-center gap-2 mt-1 text-xs text-ink-500 mbx-tool transition <?= $out ? '' : 'justify-end' ?>">
                      <?php if (ip_can_react($plat) && !$isSandboxConv): ?>
                        <form method="post" class="inline-flex gap-0.5"><?= csrf_field() ?><input type="hidden" name="action" value="react"><input type="hidden" name="message_id" value="<?= e($mid) ?>">
                          <?php foreach (['👍', '❤️', '😂', '😮', '😢', '🙏'] as $em): ?><button name="emoji" value="<?= e($em) ?>" class="hover:scale-125 transition p-1" title="<?= e(t('التفاعل بـ %s', $em)) ?>" aria-label="<?= e(t('التفاعل بـ %s', $em)) ?>"><?= $em ?></button><?php endforeach; ?>
                        </form>
                      <?php endif; ?>
                      <?php if ($out && ip_can_edit($plat)): ?>
                        <?php if (can('inbox.manage')): ?><details class="inline"><summary class="cursor-pointer link"><?= e(t('تعديل')) ?></summary>
                          <form method="post" class="flex gap-1 mt-1"><?= csrf_field() ?><input type="hidden" name="action" value="edit_msg"><input type="hidden" name="message_id" value="<?= e($mid) ?>">
                            <textarea name="text" data-ai="polish_reply,translate_ctx" required maxlength="4096" aria-label="<?= e(t('تعديل')) ?>" rows="3" dir="auto" class="input text-xs py-1"><?= e($m['message'] ?? '') ?></textarea><button class="btn-ghost text-xs"><?= e(t('حفظ')) ?></button></form>
                        </details><?php endif; ?>
                      <?php endif; ?>
                      <?php if ($out && ip_can_delete($plat) && can('inbox.manage')): ?>
                        <form method="post" class="inline" data-confirm="<?= e(t('حذف هذه الرسالة؟')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete_msg"><input type="hidden" name="message_id" value="<?= e($mid) ?>"><button class="btn-danger-ghost !py-1.5 !px-3 !text-sm"><?= e(t('حذف')) ?></button></form>
                      <?php endif; ?>
                    </div>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
    <?php
}

render(t('الرسائل'), 'inbox', function () use ($z, $scan, $scanQ, $folder, $status, $platform, $acctFilter, $q, $base, $here, $cursor, $threadError, $accounts, $convs, $next, $messages, $current, $convId, $accId, $apiError, $pageLabels, $convLabels, $labelError, $posts, $comments, $currentPost, $postId, $msgPlatforms, $olderCur, $optOut) {
    if (!$z) { no_api_box(); return; }
    if ($apiError) { echo '<div role="alert" class="mb-3">'; error_box($apiError); echo '</div>'; }
    $retry = '<a class="btn-ghost !py-1.5 !text-xs" href="' . e(url('inbox', $here + ['c' => $convId, 'a' => $accId, 'post' => $postId])) . '">' . e(t('إعادة المحاولة')) . '</a>';
    $folders = ['inbox' => t('الوارد'), 'requests' => t('طلبات الرسائل'), 'comments' => t('رد خاص على تعليق')];
    $plat = $current['platform'] ?? '';
    // الرقم التجريبي المشترك لواتساب: الإرسال بس، من غير تفاعلات
    $isSandboxConv = false;
    if ($plat === 'whatsapp' && $accId !== '') {
        try {
            $sk = 'wa_sandbox:' . (int)ws('id') . ':' . $accId; $sv = mi_cache_get($sk, 3600); // نوع الرقم لا يتغير: يُسأل عنه مرة في الساعة
            if ($sv === null) {
                $sv = 0; foreach ($z->request('GET', '/v1/accounts', ['platform' => 'whatsapp', 'includeSandbox' => 'true'])['accounts'] ?? [] as $wa) if (($wa['_id'] ?? '') === $accId && !empty($wa['metadata']['isSandbox'])) $sv = 1;
                mi_cache_put($sk, $sv);
            }
            $isSandboxConv = (bool)$sv;
        } catch (Throwable $t) {
        }
    }
    echo platform_sprite(array_column($accounts, 'platform'));
    ?>
    <div data-live-root<?= $apiError ? ' data-live-error' : '' ?>>
    <?php
      $fIcon = ['inbox' => 'inbox', 'requests' => 'user_plus', 'comments' => 'chat'];
      $fN = ($folder === 'inbox' && $status === 'archived' ? 1 : 0) + ($platform !== '' ? 1 : 0) + ($acctFilter !== '' ? 1 : 0);
      // المنصات المربوطة فقط (والمختارة حاليًا)
      $havePl = array_unique(array_map(function ($a) { return (string)($a['platform'] ?? ''); }, $accounts));
      $showPl = array_values(array_filter($msgPlatforms, function ($p) use ($havePl, $platform) { return !$havePl || $p === $platform || in_array($p, $havePl, true); }));
      $showAcc = array_filter($accounts, function ($a) use ($folder, $msgPlatforms) { return in_array((string)($a['platform'] ?? ''), $folder === 'comments' ? ['facebook', 'instagram'] : $msgPlatforms, true); });
      $newest = $cursor !== '' || $scan ? '<a href="' . e(url('inbox', $base)) . '" class="block text-center p-3 text-sm link border-b border-ink-100">' . e(t('العودة إلى الأحدث')) . '</a>' : '';
    ?>
    <div class="ib-top">
    <nav class="ui-tabs !mb-3" aria-label="<?= e(t('الرسائل')) ?>">
      <?php foreach ($folders as $k => $lbl): ?><a href="<?= e(url('inbox', $k === 'inbox' ? [] : ['folder' => $k])) ?>"<?= $folder === $k ? ' aria-current="page"' : '' ?>><?= ui_icon($fIcon[$k], 'w-4 h-4') ?><?= e($lbl) ?></a><?php endforeach; ?>
    </nav>
    <div class="ib-tools flex flex-wrap items-center gap-2 mb-3">
      <?php if ($folder === 'inbox'): ?>
        <form method="get" class="relative flex-1 min-w-[12rem]"><input type="hidden" name="p" value="inbox">
          <?php foreach (['status' => $status !== 'active' ? $status : '', 'platform' => $platform, 'acct' => $acctFilter] as $hk => $hv): if ($hv !== ''): ?><input type="hidden" name="<?= $hk ?>" value="<?= e($hv) ?>"><?php endif; endforeach; ?>
          <span class="absolute inset-y-0 start-3 grid place-items-center text-ink-400 pointer-events-none"><?= ui_icon('search', 'w-4 h-4') ?></span>
          <input type="search" name="q" value="<?= e($q) ?>" maxlength="200" dir="auto" aria-label="<?= e(t('البحث')) ?>" class="input !mt-0 !h-10 !py-0 ps-9 text-sm" placeholder="<?= e(t('دور في الرسائل والأسماء والأرقام...')) ?>  ( / )" id="ibx-q">
        </form>
        <?php if ($q !== ''): ?><a href="<?= e(url('inbox', array_diff_key($base, ['q' => 1]))) ?>" class="link text-sm"><?= e(t('مسح البحث')) ?></a><?php if (mb_strlen($q) < 2): ?><span class="text-xs text-amber-700" role="status"><?= e(t('اكتب حرفين على الأقل للبحث.')) ?></span><?php endif; ?><?php endif; ?>
      <?php else: ?><div class="flex-1"></div><?php endif; ?>
      <button type="button" popovertarget="ibx-filt" class="tb h-10 px-3 gap-1.5 text-sm <?= $fN ? '!border-brand-400 !bg-brand-50 !text-brand-700' : '' ?>"><?= ui_icon('filter', 'w-4 h-4') ?><?= e(t('فلترة')) ?><?php if ($fN): ?><span class="rounded-full bg-brand-600 text-[#fff] text-[10px] px-1.5"><?= $fN ?></span><?php endif; ?></button>
      <form id="ibx-filt" popover method="get" class="m-0 w-[min(340px,92vw)] rounded-2xl border border-ink-200 bg-white p-4 shadow-2xl space-y-3">
        <input type="hidden" name="p" value="inbox">
        <?php if ($folder !== 'inbox'): ?><input type="hidden" name="folder" value="<?= e($folder) ?>"><?php endif; ?>
        <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
        <?php if ($folder === 'inbox'): ?><label class="block"><span class="text-[11px] text-ink-500"><?= e(t('الحالة')) ?></span>
          <select name="status" class="input !py-1.5 text-sm"><option value="active" <?= $status === 'active' ? 'selected' : '' ?>><?= e(t('النشطة')) ?></option><option value="archived" <?= $status === 'archived' ? 'selected' : '' ?>><?= e(t('المؤرشفة')) ?></option></select></label><?php endif; ?>
        <?php if ($folder !== 'comments'): ?><label class="block"><span class="text-[11px] text-ink-500"><?= e(t('المنصة')) ?></span>
          <select name="platform" class="input !py-1.5 text-sm"><option value=""><?= e(t('كل المنصات')) ?></option><?php foreach ($showPl as $pl): ?><option value="<?= e($pl) ?>" <?= $platform === $pl ? 'selected' : '' ?>><?= e(platform_label($pl)) ?></option><?php endforeach; ?></select></label><?php endif; ?>
        <label class="block"><span class="text-[11px] text-ink-500"><?= e(t('الحساب')) ?></span>
          <select name="acct" class="input !py-1.5 text-sm"><option value=""><?= e(t('كل الحسابات')) ?></option><?php foreach ($showAcc as $a): ?><option value="<?= e($a['_id']) ?>" <?= $acctFilter === $a['_id'] ? 'selected' : '' ?>><?= e(ip_account_label($a)) ?></option><?php endforeach; ?></select></label>
        <div class="flex items-center gap-3"><button class="btn-primary !py-1.5 !text-xs"><?= e(t('تطبيق')) ?></button>
        <?php if ($fN): ?><a href="<?= e(url('inbox', array_intersect_key($base, ['folder' => 1, 'q' => 1]))) ?>" class="link text-xs !text-ink-500"><?= e(t('امسح الفلاتر')) ?></a><?php endif; ?></div>
      </form>
      <?php if ($folder === 'inbox'): ?><button type="button" id="camp-dock-btn" aria-expanded="false" aria-controls="camp-dock" class="tb h-10 gap-2 px-3 text-sm"><?= ui_icon('megaphone', 'w-4 h-4') ?><span><?= e(t('الحملات')) ?></span><span id="camp-live" class="hidden w-2 h-2 rounded-full bg-lime-500 animate-pulse"></span></button><?php endif; ?>
      <?php if ($folder === 'inbox' && $convs && can('ai.use') && (can('inbox.reply') || can('inbox.manage')) && ai_feature_on('classify_btn') && ai_connection()): ?><button type="button" id="ibx-cls" class="tb h-10 gap-2 px-3 text-sm" title="<?= e(t('يحدد العاجل ونية الشراء في أحدث الرسائل، ويُحسب من رصيد الذكاء الاصطناعي')) ?>"><?= ui_icon('spark', 'w-4 h-4') ?><span><?= e(t('صنّف الآن')) ?></span></button><?php endif; ?>
    </div>
    </div>

    <?php if ($folder === 'requests'): ?>
      <p class="text-xs text-ink-500 mb-3"><?= e(t('طلبات الرسائل: ناس بعتولك لأول مرة على صفحة فيسبوك. أول رد منك بيقبل الطلب وينقل المحادثة للوارد.')) ?></p>
    <?php elseif ($folder === 'comments'): ?>
      <p class="text-xs text-ink-500 mb-3"><?= e(t('ابعت رسالة خاصة لصاحب تعليق على فيسبوك أو إنستجرام. مسموح برسالة واحدة لكل تعليق خلال 7 أيام من كتابته.')) ?></p>
    <?php endif; ?>

    <?php if ($folder === 'comments'): ?>
    <div class="grid lg:grid-cols-3 gap-4 mbx-h">
      <div data-live="list" class="card overflow-y-auto min-h-0 <?= $postId ? 'hidden lg:block' : '' ?>"><?= live_mark('list') ?>
        <?= $newest ?>
        <?php if (!$posts && !$apiError): ?><div class="ds-state !border-0"><div class="ds-state-ico"><?= ui_icon('chat', 'w-6 h-6') ?></div><div class="ds-state-title"><?= e($next ? t('لا توجد منشورات فيسبوك أو إنستغرام في هذه الصفحة.') : t('لا توجد منشورات عليها تعليقات.')) ?></div></div><?php endif; ?>
        <?php foreach ($posts as $p): $on = (string)$p['id'] === $postId; ?>
          <a href="<?= e(url('inbox', $here + ['post' => $p['id'], 'a' => $p['accountId']])) ?>" <?= $on ? 'aria-current="true" ' : '' ?>class="flex gap-3 p-4 border-b border-ink-100 hover:bg-ink-50 <?= $on ? 'bg-brand-50' : '' ?>">
            <?php if (ip_safe_url($p['picture'] ?? '') !== ''): ?><img src="<?= e($p['picture']) ?>" class="w-12 h-12 rounded-lg object-cover bg-ink-100 shrink-0" loading="lazy" referrerpolicy="no-referrer" alt=""><?php endif; ?>
            <div class="flex-1 min-w-0">
              <p class="text-sm line-clamp-2" dir="auto"><?= e(mb_substr((string)($p['content'] ?? ''), 0, 120) ?: t('(منشور بدون نص)')) ?></p>
              <p class="text-[11px] text-ink-500 mt-1"><?= e(platform_label($p['platform'] ?? '')) ?> · <?= e(t('%s تعليق', (int)($p['commentCount'] ?? 0))) ?></p>
            </div>
          </a>
        <?php endforeach; ?>
        <?php if ($next): ?><a href="<?= e(url('inbox', ['cursor' => $next] + $base)) ?>" class="block text-center p-3 text-sm link"><?= e(t('أقدم')) ?></a><?php endif; ?>
      <?= live_mark('/list') ?></div>
      <div class="lg:col-span-2 card overflow-y-auto min-h-0 <?= $postId ? '' : 'hidden lg:block' ?>">
        <?php if (!$postId): ?>
          <div class="ds-state !border-0"><div class="ds-state-ico"><?= ui_icon('chat', 'w-6 h-6') ?></div><div class="ds-state-title"><?= e(t('اختر منشورًا لعرض تعليقاته')) ?></div></div>
        <?php else: ?>
          <div class="p-4 border-b border-ink-200 flex items-center gap-3">
            <a href="<?= e(url('inbox', $here)) ?>" class="lg:hidden inline-flex items-center gap-1 link text-sm"><svg class="w-4 h-4 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" viewBox="0 0 24 24"><path d="M15 6l-6 6 6 6"/></svg><?= e(t('رجوع')) ?></a>
            <p class="text-sm line-clamp-2 flex-1" dir="auto"><?= e(mb_substr((string)($currentPost['content'] ?? ''), 0, 200) ?: ($currentPost ? t('(منشور بدون نص)') : t('منشور من صفحة أقدم'))) ?></p>
          </div>
          <div class="p-4 space-y-5" id="thread" data-comments><?= live_mark('thread') ?>
            <?php if ($threadError): ?><div role="alert" class="space-y-2"><?php error_box($threadError); ?><?= $retry ?></div><?php elseif (!$comments): ?><p class="text-sm text-ink-500"><?= e(t('لا توجد تعليقات.')) ?></p><?php endif; ?>
            <?php foreach ($comments as $c) ip_private_reply_block($c, $postId, $accId, false, url('inbox', $here + ['post' => $postId, 'a' => $accId])); ?>
          <?= live_mark('/thread') ?></div>
        <?php endif; ?>
      </div>
    </div>
    </div>
    <?php return; endif; ?>

    <?php
      $aiOn = ai_connection() && can('ai.use');
      $pageIds = array_map('strval', array_column($convs, 'id')); if ($convId !== '') $pageIds[] = $convId; $pageIds = array_values(array_unique($pageIds));
      $aiLab = ($aiOn && ai_feature_on('classify_btn')) ? ai_labels((int)ws('id'), $pageIds) : [];
      $catL = ['inquiry' => t('استفسار'), 'complaint' => t('شكوى'), 'purchase' => t('طلب شراء'), 'support' => t('دعم'), 'praise' => t('إطراء'), 'spam' => t('سبام'), 'other' => t('أخرى')];
      $ago = function ($iso) {
          $ts = strtotime((string)$iso); if (!$ts) return '';
          $d = max(0, time() - $ts);
          if ($d < 60) return t('الآن'); if ($d < 3600) return t('%s د', (int)($d / 60)); if ($d < 86400) return t('%s س', (int)($d / 3600));
          if ($d < 7 * 86400) return t('%s ي', (int)($d / 86400)); return fmt_date($iso, 'd/m');
      };
      $unreadTotal = count(array_filter($convs, function ($c) { return !empty($c['unreadCount']); })); // محادثات لا رسائل: الرقم بجوار عدد المحادثات
      $meta = conv_meta_all((int)ws('id'), $pageIds); $members = inbox_members((int)ws('id')); $names = ws_members((int)ws('id')); $me = (int)(current_user()['id'] ?? 0); $states = conv_states();
      $ini = function ($n) { $n = trim((string)$n); return $n === '' ? '?' : mb_strtoupper(mb_substr($n, 0, 1)); };
      $txt = function ($v) { return trim(is_array($v) ? (string)($v['text'] ?? $v['message'] ?? '') : (string)$v); };
    ?>
    <div class="grid lg:grid-cols-[23rem_1fr] 2xl:grid-cols-[23rem_1fr_19rem] gap-4 mbx-h" id="ibx"<?= $convId ? ' data-open="1"' : '' ?><?= $scan ? ' data-scan="' . e(($scan['unread'] ? 1 : 0) . '|' . ($scan['mine'] ? 1 : 0) . '|' . $scan['state']) . '" data-home="' . e(url('inbox', $base)) . '"' : '' ?>>
      <!-- قائمة المحادثات -->
      <div class="card flex flex-col min-h-0 overflow-hidden <?= $convId ? 'hidden lg:flex' : 'flex' ?>">
        <h2 class="sr-only"><?= e(t('قائمة المحادثات')) ?></h2>
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1 px-3 py-2 border-b border-ink-200 shrink-0">
          <label class="flex items-center gap-2 text-xs text-ink-600 cursor-pointer select-none" title="<?= e(t('تحديد الكل')) ?>">
            <input type="checkbox" id="ibx-all" class="w-4 h-4 rounded">
            <span id="ibx-count" class="tabular-nums"><?= e(t('%s محادثة', count($convs) . ($next ? '+' : ''))) ?></span>
          </label>
          <?php if ($unreadTotal): ?><span class="rounded-full bg-red-100 text-red-700 px-2 py-0.5 text-[11px] font-medium"><?= e(t('%s غير مقروءة', $unreadTotal . ($next ? '+' : ''))) ?></span><?php endif; ?>
          <div class="basis-full flex items-center gap-1 overflow-x-auto -mx-1 px-1 [&>*]:shrink-0" style="scrollbar-width:none">
            <?php if ($aiLab !== [] || ($aiOn && ai_feature_on('classify_btn'))): ?>
              <button type="button" data-ibx-filter="urgent" aria-pressed="false" class="ibx-f h-8 px-2.5 rounded-lg text-xs text-ink-600 hover:bg-ink-100 inline-flex items-center gap-1" title="<?= e(t('العاجل أولًا')) ?>"><?= ui_icon('alert', 'w-3.5 h-3.5') ?><span><?= e(t('العاجل')) ?></span></button>
              <button type="button" data-ibx-filter="intent" aria-pressed="false" class="ibx-f h-8 px-2.5 rounded-lg text-xs text-ink-600 hover:bg-ink-100 inline-flex items-center gap-1" title="<?= e(t('نية شراء')) ?>"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M3 4h2l2.4 11h10.2L20 8H6.2M9 20a1 1 0 100-2 1 1 0 000 2zM17 20a1 1 0 100-2 1 1 0 000 2z"/></svg><span><?= e(t('شراء')) ?></span></button>
            <?php endif; ?>
            <button type="button" data-ibx-filter="unread" aria-pressed="false" class="ibx-f h-8 px-2.5 rounded-lg text-xs text-ink-600 hover:bg-ink-100" title="<?= e(t('غير المقروءة فقط')) ?>"><?= e(t('غير مقروء')) ?></button>
            <button type="button" data-ibx-filter="mine" aria-pressed="false" class="ibx-f h-8 px-2.5 rounded-lg text-xs text-ink-600 hover:bg-ink-100" title="<?= e(t('المسندة لي')) ?>"><?= e(t('لي')) ?></button>
            <select id="ibx-state" aria-label="<?= e(t('الحالة')) ?>" class="h-8 rounded-lg border-0 bg-transparent text-xs text-ink-600 hover:bg-ink-100 cursor-pointer pe-6" title="<?= e(t('الحالة')) ?>"><option value=""><?= e(t('كل الحالات')) ?></option><?php foreach ($states as $sk => $sl): ?><option value="<?= $sk ?>"><?= e($sl) ?></option><?php endforeach; ?></select>
          </div>
        </div>
        <div id="ibx-none" class="hidden ds-state !border-0"><div class="ds-state-title"><?= e(t('لا توجد محادثات تطابق الفلاتر الحالية.')) ?></div><div class="ds-state-actions"><button type="button" id="ibx-freset" class="btn-ghost !py-1.5 !text-xs"><?= e(t('امسح الفلاتر')) ?></button></div></div>
        <div data-live="list" class="flex-1 min-h-0 overflow-y-auto"><?= live_mark('list') ?>
          <?= $newest ?>
          <?php if (!$convs && !$apiError): ?>
            <div class="ds-state !border-0"><div class="ds-state-ico"><?= ui_icon('chat', 'w-6 h-6') ?></div><div class="ds-state-title"><?= e(mb_strlen($q) >= 2 ? t('لا توجد نتائج لهذا البحث.') : ($fN ? t('لا توجد محادثات تطابق الفلاتر الحالية.') : t('لا توجد رسائل.'))) ?></div></div>
          <?php endif; ?>
          <?php foreach ($convs as $c): $on = (string)$c['id'] === $convId; $lb = $aiLab[$c['id']] ?? null; $un = (int)($c['unreadCount'] ?? 0); $nm = (string)($c['participantName'] ?? $c['participantUsername'] ?? t('بدون اسم')); ?>
            <div class="ibx-item group relative flex items-stretch border-b border-ink-100 transition <?= $on ? 'bg-brand-50/70' : 'hover:bg-ink-50' ?>" data-key="<?= e($c['id'] . '|' . $c['accountId']) ?>" data-nm="<?= e((string)($c['participantName'] ?? '')) ?>" data-urg="<?= (int)($lb['urgency'] ?? 0) ?>" data-intent="<?= (int)($lb['intent'] ?? 0) ?>" data-unread="<?= $un ? 1 : 0 ?>" data-mine="<?= (int)(($meta[(string)$c['id']]['assignee_id'] ?? 0) == $me && $me) ?>" data-state="<?= e($meta[(string)$c['id']]['state'] ?? 'open') ?>"<?= $on ? ' data-on="1"' : '' ?>>
              <?php if ($on): ?><span class="absolute inset-y-0 start-0 w-1 bg-brand-600 rounded-e"></span><?php endif; ?>
              <label class="ibx-cb flex items-center ps-3 pe-1 cursor-pointer"><input type="checkbox" class="ibx-sel w-4 h-4 rounded opacity-60 group-hover:opacity-100 checked:opacity-100 focus:opacity-100 transition" aria-label="<?= e($nm) ?>"></label>
              <a href="<?= e(url('inbox', $here + ['c' => $c['id'], 'a' => $c['accountId']])) ?>"<?= $on ? ' aria-current="true"' : '' ?> class="flex-1 min-w-0 flex gap-3 py-3 pe-3">
                <?= avatar_with_platform($c['participantPicture'] ?? null, $nm, (string)($c['platform'] ?? '')) ?>
                <div class="flex-1 min-w-0">
                  <div class="flex items-center gap-2">
                    <span class="text-sm truncate <?= $un ? 'font-semibold text-ink-900' : 'font-medium text-ink-800' ?>"><?= e($nm) ?></span>
                    <?php $mt = $meta[(string)$c['id']] ?? null; if ($mt && $mt['state'] !== 'open'): ?><span class="shrink-0 rounded-md px-1.5 py-0.5 text-[10px] <?= $mt['state'] === 'closed' ? 'bg-ink-100 text-ink-500' : 'bg-cyan-100 text-cyan-700' ?>"><?= e($states[$mt['state']] ?? '') ?></span><?php endif; ?>
                    <?php if ($mt && $mt['assignee_id'] && isset($names[(int)$mt['assignee_id']])): ?><span class="shrink-0 w-5 h-5 rounded-md bg-gradient-to-br from-brand-600 to-cyan-500 text-[#fff] text-[10px] font-semibold flex items-center justify-center" role="img" aria-label="<?= e(t('مسندة إلى %s', $names[(int)$mt['assignee_id']])) ?>" title="<?= e(t('مسندة إلى %s', $names[(int)$mt['assignee_id']])) ?>"><?= e($ini($names[(int)$mt['assignee_id']])) ?></span><?php endif; ?>
                    <span class="ms-auto shrink-0 text-[11px] <?= $un ? 'text-brand-700 font-medium' : 'text-ink-400' ?>"><?= e($ago($c['lastMessageAt'] ?? $c['updatedTime'] ?? '')) ?></span>
                  </div>
                  <div class="flex items-center gap-2 mt-0.5">
                    <p class="text-xs truncate flex-1 <?= $un ? 'text-ink-800' : 'text-ink-500' ?>" dir="auto"><?= e($txt($c['matchSnippet'] ?? $c['lastMessage'] ?? '') ?: t('(رسالة بلا نص)')) ?></p>
                    <?php if ($un): ?><span data-un aria-label="<?= e(t('%s غير مقروءة', $un)) ?>" class="shrink-0 min-w-[20px] h-5 px-1.5 rounded-full bg-brand-600 text-[#fff] text-[11px] font-semibold flex items-center justify-center"><?= $un ?></span><?php endif; ?>
                    <?php if (!empty($c['matchCount'])): ?><span class="badge"><?= e(t('%s نتيجة', (int)$c['matchCount'])) ?></span><?php endif; ?>
                  </div>
                  <?php if ($lb): ?>
                    <div class="flex flex-wrap gap-1 mt-1.5" title="<?= e($lb['summary']) ?>">
                      <?php if ((int)$lb['urgency'] === 3): ?><span class="rounded-md bg-red-100 text-red-700 px-1.5 py-0.5 text-[10px] font-medium"><?= e(t('عاجل')) ?></span><?php endif; ?>
                      <?php if ($lb['intent']): ?><span class="rounded-md bg-lime-100 text-lime-700 px-1.5 py-0.5 text-[10px] font-medium"><?= e(t('نية شراء')) ?></span><?php endif; ?>
                      <span class="rounded-md bg-ink-100 text-ink-600 px-1.5 py-0.5 text-[10px]"><?= e($catL[$lb['category']] ?? $lb['category']) ?></span>
                      <?php if (in_array($lb['sentiment'], ['angry', 'upset'], true)): ?><span class="rounded-md bg-amber-100 text-amber-700 px-1.5 py-0.5 text-[10px]"><?= $lb['sentiment'] === 'angry' ? e(t('غاضب')) : e(t('متضايق')) ?></span><?php endif; ?>
                    </div>
                  <?php endif; ?>
                </div>
              </a>
            </div>
          <?php endforeach; ?>
          <?php if ($next && $folder === 'inbox' && $q === ''): ?><div id="ibx-older" class="hidden p-3 text-center text-xs text-ink-500"><?= e(t('الفلتر يعرض ما ظهر في القائمة وحدها.')) ?> <a class="link text-sm" data-u="<?= e(url('inbox', $base + ['scan' => '1'])) ?>" href="<?= e(url('inbox', $base)) ?>"><?= e(t('ابحث في المحادثات الأقدم')) ?></a></div><?php endif; ?>
          <?php if ($next): ?><a id="ibx-next" href="<?= e(url('inbox', ['cursor' => $next] + $base + $scanQ)) ?>" class="block text-center p-3 text-sm link"><?= e(t('أقدم')) ?></a><?php endif; ?>
        <?= live_mark('/list') ?></div>
        <!-- شريط الإجراءات على المحدد -->
        <div id="ibx-bar" class="hidden shrink-0 border-t border-ink-200 bg-white p-2">
          <div class="flex items-center gap-2 px-1 pb-2 text-xs"><b class="text-ink-900" id="ibx-n">0</b><span class="text-ink-500"><?= e(t('محدد')) ?></span><span id="ibx-off" class="text-amber-700" role="status"></span><button type="button" id="ibx-clear" class="ms-auto link !text-ink-500"><?= e(t('إلغاء التحديد')) ?></button></div>
          <div class="grid grid-cols-2 gap-1.5">
            <?php if ($aiOn && ai_feature_on('classify_btn')): ?><button type="button" data-op="classify" class="ibx-op btn-ghost !py-1.5 !text-xs !justify-start"><?= ai_icon('spark', 'w-3.5 h-3.5 text-brand-600') ?><?= e(t('تصنيف بالذكاء الاصطناعي')) ?></button><?php endif; ?>
            <button type="button" data-op="read" class="ibx-op btn-ghost !py-1.5 !text-xs !justify-start"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M2 12l5 5L18 6M12 17l1 1L22 9"/></svg><?= e(t('تعليم كمقروء')) ?></button>
            <button type="button" data-op="<?= $status === 'archived' ? 'unarchive' : 'archive' ?>" class="ibx-op btn-ghost !py-1.5 !text-xs !justify-start"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M3 5h18v4H3zM5 9v10h14V9M10 13h4"/></svg><?= e($status === 'archived' ? t('أعدها إلى النشطة') : t('أرشفة')) ?></button>
            <button type="button" id="ibx-camp-open" class="btn-primary !py-1.5 !text-xs !justify-start"><?= ui_icon('megaphone', 'w-3.5 h-3.5') ?><?= e(t('حملة رسائل')) ?></button>
          </div>
        </div>
      </div>

      <!-- المحادثة -->
      <div class="card flex flex-col min-h-0 overflow-hidden <?= $convId ? 'flex' : 'hidden lg:flex' ?>">
        <?php if (!$convId): ?>
          <div id="ibx-empty" class="flex-1 flex flex-col items-center justify-center text-center p-8">
            <div class="w-16 h-16 rounded-3xl bg-gradient-to-br from-brand-600/10 to-cyan-500/10 text-brand-600 flex items-center justify-center mb-4"><?= ui_icon('chat', 'w-8 h-8') ?></div>
            <p class="font-medium text-ink-900"><?= e(t('اختار محادثة من القائمة')) ?></p>
            <p class="text-xs text-ink-500 mt-1"><?= e(t('أو حدد كذا محادثة من المربعات علشان تصنّفها أو تبعت لهم حملة.')) ?></p>
            <p class="text-[11px] text-ink-400 mt-4"><kbd class="px-1.5 py-0.5 rounded border border-ink-200 bg-ink-50">J</kbd> <kbd class="px-1.5 py-0.5 rounded border border-ink-200 bg-ink-50">K</kbd> <?= e(t('للتنقل')) ?> · <kbd class="px-1.5 py-0.5 rounded border border-ink-200 bg-ink-50">X</kbd> <?= e(t('للتحديد')) ?> · <kbd class="px-1.5 py-0.5 rounded border border-ink-200 bg-ink-50">R</kbd> <?= e(t('للرد')) ?></p>
          </div>
        <?php elseif (!$current && !empty($GLOBALS['ibx_away'])): ?>
          <div class="flex-1 flex items-center justify-center p-8"><?php away_box($GLOBALS['ibx_away'], ['to' => 'inbox', 'c' => $convId, 'a' => $accId], url('inbox', $here)); ?></div>
        <?php elseif (!$current): ?>
          <div class="flex-1 flex items-center justify-center p-8"><div class="ds-state !border-0" role="alert"><div class="ds-state-ico"><?= ui_icon('alert', 'w-6 h-6') ?></div><div class="ds-state-title"><?= e(t('تعذّر فتح المحادثة')) ?></div><div class="ds-state-text"><?= e($threadError ?: t('هذه المحادثة لم تعد موجودة على المنصة.')) ?></div><div class="ds-state-actions"><?= $retry ?><a class="btn-primary !py-1.5 !text-xs" href="<?= e(url('inbox', $here)) ?>"><?= e(t('العودة إلى القائمة')) ?></a></div></div></div>
        <?php else: $isRequest = $folder === 'requests' || ($current['folder'] ?? '') === 'requests'; $archived = ($current['status'] ?? '') === 'archived'; ?>
          <div class="msgx-ch px-4 h-16 border-b border-ink-200 flex items-center gap-3 shrink-0">
            <a href="<?= e(url('inbox', $here)) ?>" class="lg:hidden p-2 -ms-2 rounded-lg hover:bg-ink-100" aria-label="<?= e(t('رجوع')) ?>"><svg class="w-5 h-5 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" viewBox="0 0 24 24"><path d="M15 6l-6 6 6 6"/></svg></a>
            <?= avatar_with_platform($current['participantPicture'] ?? null, (string)($current['participantName'] ?? ''), $plat) ?>
            <div class="min-w-0"><h2 class="font-semibold text-ink-900 truncate"><?= e($current['participantName'] ?? $current['participantUsername'] ?? t('محادثة')) ?></h2>
              <div class="text-[11px] text-ink-500 truncate"><?= e(platform_label($plat)) ?><?php if (!empty($current['participantUsername'])): ?> · <span dir="ltr">@<?= e(ltrim((string)$current['participantUsername'], '@')) ?></span><?php endif; ?></div></div>
            <?php if ($optOut): ?><span class="badge ib-optout" title="<?= e(t('طلب إيقاف الرسائل، فلا تصله حملات. يمكنك الرد على رسائله.')) ?>"><?= e(t('ألغى الاشتراك في الرسائل التسويقية')) ?></span><?php endif; ?>
            <?php foreach ($convLabels as $l): ?>
              <form method="post" class="inline ib-hl"><?= csrf_field() ?><input type="hidden" name="action" value="label_remove"><input type="hidden" name="label_id" value="<?= e($l['id']) ?>">
                <button class="badge" title="<?= e(t('شيل التصنيف')) ?>" aria-label="<?= e(t('شيل التصنيف')) ?>: <?= e($l['name'] ?? '') ?>"><?= e($l['name'] ?? '') ?> ×</button></form>
            <?php endforeach; ?>
            <div class="msgx-acts ms-auto shrink-0 flex items-center gap-1.5">
              <button type="button" id="ibx-info" class="inline-flex 2xl:hidden tb w-9 h-9 !h-9 justify-center" aria-expanded="false" aria-controls="ibx-side" aria-label="<?= e(t('بيانات العميل')) ?>" title="<?= e(t('بيانات العميل')) ?>"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" viewBox="0 0 24 24"><path d="M12 21a9 9 0 100-18 9 9 0 000 18zM12 11v5M12 8h.01"/></svg></button>
              <?php if (!$isRequest): ?>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="<?= $archived ? 'unarchive' : 'archive' ?>">
                  <button class="tb w-9 h-9 !h-9 justify-center" title="<?= e($archived ? t('أعدها إلى النشطة') : t('أرشفة')) ?> (E)" aria-label="<?= e($archived ? t('أعدها إلى النشطة') : t('أرشفة')) ?>" data-ibx-archive><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M3 5h18v4H3zM5 9v10h14V9M10 13h4"/></svg></button></form>
              <?php endif; ?>
              <?php if (can('inbox.manage')): ?>
                <form method="post" data-confirm="<?= e(t('حذف هذه المحادثة وكل رسائلها وملاحظات الفريق عليها؟ لا يمكن استعادتها.')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete_conv">
                  <button class="tb w-9 h-9 !h-9 justify-center hover:!text-red-600 hover:!border-red-200" title="<?= e(t('حذف المحادثة')) ?>" aria-label="<?= e(t('حذف المحادثة')) ?>"><?= ui_icon('trash', 'w-4 h-4') ?></button></form>
              <?php endif; ?>
            </div>
          </div>
          <?php if ($labelError): ?><p class="px-4 py-2 border-b border-ink-100 text-xs text-amber-700" role="status"><?= e(t('تعذّر تحميل تصنيفات الصفحة: %s', $labelError)) ?></p><?php endif; ?>
          <?php if (is_array($pageLabels)): ?>
            <details class="px-3 py-2 border-b border-ink-100 text-sm">
              <summary class="cursor-pointer text-[11px] text-ink-400 hover:text-ink-700 w-fit"><?= e(t('تصنيفات الصفحة (فيسبوك)')) ?></summary>
              <div class="flex flex-wrap gap-2 mt-2">
                <?php $onIds = array_column($convLabels, 'id'); foreach ($pageLabels as $l): ?>
                  <span class="inline-flex items-center gap-1 border border-ink-200 rounded-full ps-2 pe-1 py-0.5 text-xs">
                    <?= e($l['name'] ?? '') ?>
                    <?php if (!in_array($l['id'], $onIds, true)): ?>
                      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="label_add"><input type="hidden" name="label_id" value="<?= e($l['id']) ?>"><button class="link" title="<?= e(t('أضف التصنيف إلى المحادثة')) ?>" aria-label="<?= e(t('أضف التصنيف إلى المحادثة')) ?>: <?= e($l['name'] ?? '') ?>">+</button></form>
                    <?php endif; ?>
                    <?php if (can('inbox.manage')): ?>
                      <form method="post" class="inline" data-confirm="<?= e(t('حذف التصنيف من الصفحة كلها؟')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="label_delete"><input type="hidden" name="label_id" value="<?= e($l['id']) ?>"><button class="text-red-600" title="<?= e(t('حذف التصنيف')) ?>" aria-label="<?= e(t('حذف التصنيف')) ?>: <?= e($l['name'] ?? '') ?>">×</button></form>
                    <?php endif; ?>
                  </span>
                <?php endforeach; ?>
                <?php if (!$pageLabels): ?><span class="text-xs text-ink-500"><?= e(t('لا توجد تصنيفات بعد.')) ?></span><?php endif; ?>
              </div>
              <form method="post" class="flex gap-2 mt-2"><?= csrf_field() ?><input type="hidden" name="action" value="label_create">
                <input name="label_name" maxlength="100" required aria-label="<?= e(t('اسم تصنيف جديد')) ?>" class="input text-sm py-1 flex-1" placeholder="<?= e(t('اسم تصنيف جديد')) ?>">
                <button class="btn-ghost text-xs"><?= e(t('إضافة')) ?></button></form>
            </details>
          <?php endif; ?>
          <div class="flex-1 min-h-0 overflow-y-auto px-4 py-5 space-y-2.5 bg-ink-50/70" id="thread" role="log" aria-live="polite" aria-label="<?= e(t('المحادثة')) ?>" tabindex="0" style="background-image:radial-gradient(rgb(var(--ink-200)/.5) 1px,transparent 1px);background-size:18px 18px"><?= live_mark('thread') ?>
            <?php if (!$threadError): ?><i hidden data-seen="<?= mo_seen_msgs($messages) ?>"></i><?php endif; ?>
            <?php if ($threadError): ?><div role="alert" class="space-y-2"><?php error_box($threadError); ?><?= $retry ?></div><?php elseif (!$messages): ?><p class="text-sm text-ink-500 text-center py-8"><?= e(t('لا توجد رسائل في هذه المحادثة.')) ?></p><?php endif; ?>
            <?php if ($olderCur !== ''): ?><div class="text-center" data-older><button type="button" class="btn-ghost !py-1.5 !text-xs" data-older-go="<?= e($olderCur) ?>"><?= e(t('رسائل أقدم')) ?></button></div><?php endif; ?>
            <?php ib_messages($messages, $plat, $isSandboxConv, $current); ?>
            <div id="bottom"></div>
          <?= live_mark('/thread') ?></div>
          <?php if ($isRequest): ?>
            <form method="post" class="p-3 border-t border-ink-200 flex gap-2 items-end">
              <?= csrf_field() ?><input type="hidden" name="action" value="accept">
              <textarea data-saved-replies data-ai="polish_reply,summarize,triage,extract,translate_ctx" name="message" rows="2" required maxlength="<?= msg_limit('facebook') ?>" dir="auto" aria-label="<?= e(t('اكتب ردّك لقبول الطلب...')) ?>" class="input flex-1 text-sm" placeholder="<?= e(t('اكتب ردّك لقبول الطلب...')) ?>"></textarea>
              <button class="btn-primary"><?= e(t('قبول ورد')) ?></button>
            </form>
          <?php else: ?>
            <?php $dr = $aiOn && ai_feature_on('auto_reply') ? (ai_drafts((int)ws('id'))[$convId] ?? null) : null; if ($dr): ?>
              <div class="mx-3 mt-2 rounded-xl border border-brand-200 bg-brand-50 p-3 text-sm" id="ai-draft">
                <div class="text-xs text-brand-700 font-medium mb-1 flex items-center gap-1.5"><?= ai_icon('spark', 'w-3.5 h-3.5') ?><?= e(t('رد مقترح جاهز (خارج المواعيد)')) ?></div>
                <p class="text-ink-800 whitespace-pre-wrap" dir="auto"><?= e($dr['text']) ?></p>
                <button type="button" class="btn-ghost !py-1 !px-2.5 !text-xs mt-2" data-use-draft><?= e(t('استخدم الرد')) ?></button>
              </div>
            <?php endif; ?>
            <?php $sgx = !$dr && $convId !== '' ? acr_sug_conv((int)ws('id'), $convId, $accId) : null; if ($sgx): ?>
              <div class="mx-3 mt-2 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm" id="ibx-sug">
                <div class="text-xs text-amber-800 font-medium mb-1"><?= e(t('رد مقترح من «%s»، لم يُرسل', (string)$sgx['name'])) ?> · <?= e(act_ago(gmdate('Y-m-d H:i:s', (int)($sgx['mt'] ?? $sgx['at'])))) ?></div>
                <p class="text-ink-800 whitespace-pre-wrap" dir="auto"><?= e((string)$sgx['rt']) ?></p>
                <div class="flex gap-2 mt-2"><button type="button" class="btn-ghost !py-1 !px-2.5 !text-xs" data-use-draft><?= e(t('استخدم الرد')) ?></button><button type="button" class="btn-ghost !py-1 !px-2.5 !text-xs" data-sug-drop="<?= e($sgx['id']) ?>" data-a="<?= e($accId) ?>"><?= e(t('تجاهل')) ?></button></div>
              </div>
            <?php endif; ?>
            <form method="post" enctype="multipart/form-data" data-optimistic class="m-3 mt-2 rounded-2xl border border-ink-200 bg-white focus-within:border-brand-400 focus-within:ring-4 focus-within:ring-brand-500/10 transition flex gap-1.5 items-end p-1.5" id="ibx-compose">
              <?= csrf_field() ?><input type="hidden" name="action" value="send"><input type="hidden" name="sid" value="<?= e(bin2hex(random_bytes(8))) ?>"><input type="hidden" name="seen" value="<?= $threadError ? '' : mo_seen_msgs($messages) ?>"><input type="hidden" name="platform" value="<?= e($plat) ?>">
              <label class="p-2.5 rounded-lg hover:bg-ink-100 cursor-pointer" title="<?= e(t('إرفاق ملف')) ?>">
                <svg class="w-5 h-5 text-ink-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M15.2 7l-6.6 6.6a2 2 0 102.8 2.8l6.4-6.6a4 4 0 00-5.6-5.6l-6.4 6.5a6 6 0 108.5 8.5L20.5 13"/></svg>
                <input type="file" name="attachment" class="sr-only" aria-label="<?= e(t('إرفاق ملف')) ?>" data-lib="any" data-lib-inline="1">
              </label>
              <textarea data-saved-replies data-ai="polish_reply,summarize,triage,extract,translate_ctx" name="message" rows="1" maxlength="<?= msg_limit($plat) ?>" dir="auto" aria-label="<?= e(t('اكتب ردك...')) ?>" class="input !mt-0 flex-1 text-sm !border-0 !ring-0 !shadow-none max-h-40" placeholder="<?= e($plat ? t('اكتب ردك على %s...', platform_label($plat)) : t('اكتب ردك...')) ?>" data-enter-submit></textarea>
              <button class="btn-primary"><?= e(t('إرسال')) ?></button>
            </form>
            <p id="ibx-file" class="hidden px-5 pb-1 text-xs text-ink-700 items-center gap-2" role="status"><span class="truncate" dir="auto"></span><button type="button" class="link !text-red-600" data-file-x><?= e(t('إزالة الملف')) ?></button></p>
            <p class="ib-hint px-5 pb-2 -mt-1 text-[11px] text-ink-500"><?= e(t('Enter للإرسال · Shift+Enter لسطر جديد')) ?></p>
          <?php endif; ?>
        <?php endif; ?>
      </div>

      <!-- بيانات العميل -->
      <aside id="ibx-side" aria-label="<?= e(t('بيانات العميل')) ?>" class="hidden 2xl:flex card flex-col min-h-0 overflow-y-auto">
        <button type="button" id="ibx-side-x" class="2xl:hidden self-end m-2 p-2 rounded-lg text-ink-500 hover:bg-ink-100" aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button>
        <?php if ($convId && $current): $lb = $aiLab[$convId] ?? null; $nm = (string)($current['participantName'] ?? $current['participantUsername'] ?? ''); ?>
          <div class="p-5 text-center border-b border-ink-100">
            <div class="flex justify-center"><?= str_replace(['w-10 h-10', 'w-11 h-11'], 'w-16 h-16', avatar_with_platform($current['participantPicture'] ?? null, $nm, $plat)) ?></div>
            <h2 class="font-semibold text-ink-900 mt-3"><?= e($nm ?: t('بدون اسم')) ?></h2>
            <?php if (!empty($current['participantUsername'])): ?><div class="text-xs text-ink-500" dir="ltr">@<?= e(ltrim((string)$current['participantUsername'], '@')) ?></div><?php endif; ?>
            <div class="inline-flex items-center gap-1.5 mt-2 rounded-full bg-ink-100 px-2.5 py-1 text-[11px] text-ink-600"><?= platform_icon($plat, 'w-3.5 h-3.5') ?><?= e(platform_label($plat)) ?><?php if (!empty($current['accountUsername'])): ?> · <?= e(trim($current['accountUsername'])) ?><?php endif; ?></div>
          </div>
          <div class="p-4 space-y-4 text-sm">
            <?php if (module_enabled('crm') && can('crm.view')):
              $lext = 'ib:' . $plat . ':' . (string)($current['participantId'] ?? $convId);
              $ll = crm_lead_by_ext($lext);
              $inTxt = implode("\n", array_map(function ($m) { return (string)($m['message'] ?? ''); }, array_filter($messages, function ($m) { return ($m['direction'] ?? '') !== 'outgoing'; })));
              $fc = crm_extract_contacts($inTxt);
              $inOnly = array_values(array_filter($messages, function ($m) { return ($m['direction'] ?? '') !== 'outgoing'; })); $lastIn = trim((string)(($inOnly ? end($inOnly) : [])['message'] ?? '')); ?>
            <div class="rounded-xl border <?= $ll ? 'border-lime-200 bg-lime-50/50' : 'border-brand-200 bg-brand-50/40' ?> p-3" data-tolead
              data-source="inbox" data-ext="<?= e($lext) ?>" data-name="<?= e($nm) ?>" data-text="<?= e(mb_substr($lastIn, 0, 600)) ?>" data-where="<?= e(platform_label($plat)) ?>"
              data-url="<?= e(url('inbox', ['c' => $convId, 'a' => $accId])) ?>">
              <?php if ($ll): ?>
                <div class="text-xs text-ink-700"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3v8a6 6 0 0012 0V3h-4v8a2 2 0 01-4 0V3zM6 7h4M14 7h4"/></svg> <?= e(t('هذا العميل مسجّل في العملاء')) ?> · <b><?= e(crm_stage_name($ll)) ?></b></div>
                <a class="link text-xs" data-lead-pop="<?= (int)$ll['id'] ?>" href="<?= e(url('prospects', ['lead' => (int)$ll['id']])) ?>"><?= e(t('افتح الـ Lead')) ?> <svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M14 5h5v5M19 5l-8 8M18 14v5H5V6h5"/></svg></a>
              <?php else: ?>
                <div class="text-xs font-semibold text-ink-900 mb-2"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3v8a6 6 0 0012 0V3h-4v8a2 2 0 01-4 0V3zM6 7h4M14 7h4"/></svg> <?= e(t('حوّله لعميل محتمل')) ?><?php if ($lb && $lb['intent']): ?> <span class="rounded-md bg-lime-100 text-lime-700 px-1.5 py-0.5 text-[10px]"><?= e(t('لديه نية شراء')) ?></span><?php endif; ?></div>
                <input class="input !mt-0 !h-8 !py-0 text-xs mb-1.5" data-f="phone" type="tel" aria-label="<?= e(t('الرقم')) ?>" dir="ltr" value="<?= e($fc['phone']) ?>" placeholder="<?= e(t('الرقم')) ?>">
                <input class="input !mt-0 !h-8 !py-0 text-xs mb-1.5" data-f="email" type="email" aria-label="<?= e(t('الإيميل')) ?>" dir="ltr" value="<?= e($fc['email']) ?>" placeholder="<?= e(t('الإيميل')) ?>">
                <?php if ($fc['phone'] || $fc['email']): ?><p class="text-[10px] text-lime-700 mb-1.5">✓ <?= e(t('وجدنا هذه البيانات في رسائله')) ?></p><?php endif; ?>
                <button type="button" class="btn-primary !py-1.5 !text-xs w-full" data-go><?= e(t('ضيفه للـ Leads')) ?></button>
              <?php endif; ?>
            </div>
            <?php endif; ?>
            <div>
              <div class="flex items-center justify-between mb-2"><h3 class="text-xs font-medium text-ink-500"><?= e(t('تحليل الذكاء الاصطناعي')) ?></h3>
                <?php if ($aiOn && ai_feature_on('classify_btn')): ?><button type="button" class="ibx-one link text-xs" data-key="<?= e($convId . '|' . $accId) ?>"><?= e($lb ? t('أعد التحليل') : t('حلّل')) ?></button><?php endif; ?></div>
              <?php if ($lb): ?>
                <div class="grid grid-cols-2 gap-2">
                  <div class="rounded-xl bg-ink-50 border border-ink-200 p-2.5"><div class="text-[10px] text-ink-500"><?= e(t('النوع')) ?></div><div class="font-medium text-ink-900"><?= e($catL[$lb['category']] ?? $lb['category']) ?></div></div>
                  <div class="rounded-xl bg-ink-50 border border-ink-200 p-2.5"><div class="text-[10px] text-ink-500"><?= e(t('الإحساس')) ?></div><div class="font-medium <?= in_array($lb['sentiment'], ['angry', 'upset'], true) ? 'text-amber-700' : 'text-ink-900' ?>"><?= e(['positive' => t('راضي'), 'neutral' => t('محايد'), 'upset' => t('متضايق'), 'angry' => t('غاضب')][$lb['sentiment']] ?? $lb['sentiment']) ?></div></div>
                  <div class="rounded-xl bg-ink-50 border border-ink-200 p-2.5"><div class="text-[10px] text-ink-500"><?= e(t('الأهمية')) ?></div><div class="flex gap-1 mt-1" role="img" aria-label="<?= (int)$lb['urgency'] ?>/3"><?php for ($i = 1; $i <= 3; $i++): ?><span class="h-1.5 flex-1 rounded-full <?= $i <= (int)$lb['urgency'] ? ((int)$lb['urgency'] === 3 ? 'bg-red-500' : 'bg-amber-500') : 'bg-ink-200' ?>"></span><?php endfor; ?></div></div>
                  <div class="rounded-xl bg-ink-50 border border-ink-200 p-2.5"><div class="text-[10px] text-ink-500"><?= e(t('نية شراء')) ?></div><div class="font-medium <?= $lb['intent'] ? 'text-lime-700' : 'text-ink-500' ?>"><?= $lb['intent'] ? e(t('أيوه')) : e(t('لأ')) ?></div></div>
                </div>
                <?php if ($lb['summary'] !== ''): ?><p class="text-xs text-ink-600 mt-2 leading-relaxed"><?= e($lb['summary']) ?></p><?php endif; ?>
              <?php else: ?><p class="text-xs text-ink-400"><?= e(t('لم تُحلَّل هذه المحادثة بعد.')) ?></p><?php endif; ?>
            </div>
            <?php if ($convLabels): ?><div><h3 class="text-xs font-medium text-ink-500"><?= e(t('التصنيفات')) ?></h3><div class="flex flex-wrap gap-1.5 mt-2"><?php foreach ($convLabels as $l): ?><span class="badge"><?= e($l['name'] ?? '') ?></span><?php endforeach; ?></div></div><?php endif; ?>
            <?php $mt = $meta[(string)$convId] ?? ['assignee_id' => null, 'state' => 'open']; $notes = conv_notes((int)ws('id'), (string)$convId); ?>
            <div class="space-y-2" id="ibx-team" data-conv="<?= e($convId) ?>" data-acc="<?= e($accId) ?>">
              <h3 class="text-xs font-medium text-ink-500"><?= e(t('الفريق')) ?></h3>
              <label class="flex items-center gap-2"><span class="text-xs text-ink-500 w-16 shrink-0"><?= e(t('مسندة إلى')) ?></span>
                <select id="ibx-assign" class="input !mt-0 !h-9 !py-0 text-sm"><option value=""><?= e(t('بدون')) ?></option><?php $as = (int)$mt['assignee_id']; if ($as && !isset($members[$as])) $members[$as] = ($names[$as] ?? t('عضو محذوف')) . ' · ' . t('بلا صلاحية رد'); foreach ($members as $mbId => $mn): ?><option value="<?= $mbId ?>" <?= $as === $mbId ? 'selected' : '' ?>><?= e($mn) ?><?= $mbId === $me ? ' (' . e(t('أنا')) . ')' : '' ?></option><?php endforeach; ?></select></label>
              <div class="flex items-center gap-2"><span class="text-xs text-ink-500 w-16 shrink-0"><?= e(t('الحالة')) ?></span>
                <div class="tb p-0.5 gap-0.5 !h-9 flex-1" id="ibx-states"><?php foreach ($states as $sk => $sl): ?><button type="button" data-state="<?= $sk ?>" aria-pressed="<?= $mt['state'] === $sk ? 'true' : 'false' ?>" class="flex-1 h-7 rounded-lg text-[11px] transition <?= $mt['state'] === $sk ? 'bg-brand-600 text-[#fff] font-medium' : 'text-ink-600 hover:bg-ink-100' ?>"><?= e($sl) ?></button><?php endforeach; ?></div></div>
            </div>
            <div>
              <h3 class="text-xs font-medium text-ink-500"><?= e(t('ملاحظات داخلية')) ?> <span class="font-normal">· <?= e(t('لا يراها العميل')) ?></span></h3>
              <div id="ibx-notes" class="space-y-2 mt-2">
                <?php foreach ($notes as $n): ?>
                  <div class="ibx-note group rounded-xl bg-amber-50 border border-amber-200 p-2.5 text-xs" data-id="<?= (int)$n['id'] ?>"><div class="flex items-center gap-1.5 text-[10px] text-amber-800 mb-1"><b><?= e(($n['name'] ?? '') ?: t('عضو محذوف')) ?></b><span>· <?= e(fmt_date($n['created_at'], 'd/m h:i A')) ?></span><?php if ((int)$n['user_id'] === $me || is_ws_owner()): ?><button type="button" class="ibx-note-del mbx-tool ms-auto p-1 text-amber-700 hover:text-red-600" aria-label="<?= e(t('حذف الملاحظة')) ?>"><?= ui_icon('x', 'w-3.5 h-3.5') ?></button><?php endif; ?></div><div class="text-ink-800 whitespace-pre-wrap" dir="auto"><?= e($n['body']) ?></div></div>
                <?php endforeach; ?>
              </div>
              <div class="flex gap-1.5 mt-2"><input id="ibx-note-in" maxlength="2000" dir="auto" aria-label="<?= e(t('اكتب ملاحظة للفريق...')) ?>" class="input !mt-0 !h-9 !py-0 text-xs flex-1" placeholder="<?= e(t('اكتب ملاحظة للفريق...')) ?>"><button type="button" id="ibx-note-add" class="btn-ghost !h-9 !py-0 !px-3 !text-xs"><?= e(t('إضافة')) ?></button></div>
            </div>
            <div class="space-y-1.5">
              <h3 class="text-xs font-medium text-ink-500"><?= e(t('إجراءات سريعة')) ?></h3>
              <?php if ($aiOn): ?>
                <button type="button" class="w-full btn-ghost !justify-start !text-xs" data-cp-insight-chat="<?= e(t('لخّص هذه المحادثة واقترح الخطوة التالية.')) ?>"><?= ai_icon('spark', 'w-3.5 h-3.5 text-brand-600') ?><?= e(t('لخّص واقترح الخطوة الجاية')) ?></button>
              <?php endif; ?>
              <button type="button" class="w-full btn-ghost !justify-start !text-xs" data-ibx-camp-one="<?= e($convId . '|' . $accId) ?>"><?= ui_icon('megaphone', 'w-3.5 h-3.5') ?><?= e(t('ضيفه لحملة رسائل')) ?></button>
            </div>
          </div>
        <?php else: ?>
          <div class="flex-1 flex items-center justify-center p-6 text-center text-xs text-ink-400"><?= e(t('بيانات العميل هتظهر هنا لما تفتح محادثة.')) ?></div>
        <?php endif; ?>
      </aside>
    </div>
    </div>

    <!-- نافذة حملة الرسائل -->
    <dialog id="camp-dlg" aria-labelledby="camp-t" class="psx-dlg w-[min(560px,94vw)] p-0 shadow-2xl backdrop:bg-ink-900/40 backdrop:backdrop-blur-[2px]">
      <form method="dialog" id="camp-form" class="flex flex-col max-h-[88vh]">
        <div class="flex items-center gap-3 px-5 h-14 border-b border-ink-200 shrink-0">
          <span class="w-9 h-9 rounded-xl bg-brand-50 text-brand-700 flex items-center justify-center"><?= ui_icon('megaphone', 'w-[18px] h-[18px]') ?></span>
          <b id="camp-t" class="flex-1 text-ink-900"><?= e(t('حملة رسائل')) ?></b>
          <button type="button" data-camp-close class="p-2 rounded-lg text-ink-400 hover:text-ink-900 hover:bg-ink-100" aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button>
        </div>
        <div class="p-5 space-y-4 overflow-y-auto">
          <div class="seg w-fit" id="camp-mode" role="group" aria-label="<?= e(t('المستلمون')) ?>"><button type="button" aria-pressed="false" data-mode="selected"><?= e(t('المحدد')) ?> (<span id="camp-sel-n">0</span>)</button><button type="button" aria-pressed="false" data-mode="all"><?= e($fN ? t('كل ما يطابق الفلاتر') : t('كل المحادثات')) ?></button></div>
          <div class="grid grid-cols-2 gap-3">
            <label class="block"><span class="label"><?= e(t('اسم الحملة')) ?></span><input name="name" maxlength="160" class="input" placeholder="<?= e(t('مثلاً: عرض نهاية الأسبوع')) ?>"></label>
            <label class="block"><span class="label"><?= e(t('عدد معين (اختياري)')) ?></span><input name="limit" type="number" min="1" max="1000" class="input" placeholder="<?= e(t('الكل')) ?>"></label>
          </div>
          <label class="block"><span class="label"><?= e(t('الرسالة')) ?></span>
            <textarea name="message" data-ai="improve,shorten,tone_friendly,tone_excited,cta" rows="5" required minlength="2" maxlength="2000" dir="auto" class="input text-sm" placeholder="<?= e(t('أهلًا {name}! لدينا عرض خاص اليوم...')) ?>"></textarea></label>
          <p class="text-[11px] text-ink-500 -mt-2"><?= e(t('اكتب {name} في أي مكان وسيُستبدل باسم العميل.')) ?></p>
          <div class="space-y-2 text-sm">
            <?php if ($aiOn): ?><label class="flex items-start gap-2.5"><input type="checkbox" name="personalize" value="1" class="mt-1"><span><b class="text-ink-900"><?= e(t('خصّص كل رسالة بالذكاء الاصطناعي')) ?></b><span class="block text-xs text-ink-500"><?= e(t('بيعدّل الرسالة لكل عميل حسب اسمه وآخر رسالة منه. بيستهلك طلب لكل عميل.')) ?></span></span></label><?php endif; ?>
            <label class="flex items-start gap-2.5"><input type="checkbox" name="only24" value="1" class="mt-1" checked><span><b class="text-ink-900"><?= e(t('من تواصلوا معنا في آخر 24 ساعة فقط (موصى به)')) ?></b><span class="block text-xs text-ink-500"><?= e(t('فيسبوك وإنستجرام وواتساب بيمنعوا رسايل ترويجية بعد 24 ساعة من آخر رسالة للعميل، وممكن يقفلوا الحساب.')) ?></span></span></label>
            <label class="flex items-start gap-2.5"><input type="checkbox" name="skip_busy" value="1" class="mt-1" checked><span><b class="text-ink-900"><?= e(t('استبعد من ينتظر رسالة من حملة أخرى')) ?></b><span class="block text-xs text-ink-500"><?= e(t('حتى لا تصل العميل رسالتان من حملتين في الوقت نفسه.')) ?></span></span></label>
            <label class="flex items-start gap-2.5"><input type="checkbox" name="skip_bad" value="1" class="mt-1" checked><span><b class="text-ink-900"><?= e(t('استبعد الشكاوي والغاضبين والسبام')) ?></b><span class="block text-xs text-ink-500"><?= e(t('حسب تصنيف الذكاء الاصطناعي.')) ?></span></span></label>
          </div>
          <label class="block"><span class="label"><?= e(t('السرعة')) ?></span>
            <select name="per_minute" class="input"><option value="10"><?= e(t('هادئة: 10 في الدقيقة')) ?></option><option value="20" selected><?= e(t('عادية: 20 في الدقيقة (موصى بها)')) ?></option><option value="40"><?= e(t('سريعة: 40 في الدقيقة')) ?></option></select></label>
          <p class="text-[11px] text-ink-400"><?= e(t('تُرسل الرسائل من طابور على دفعات حتى لا تتوقف الخدمة. يمكنك إيقافها أو إلغاؤها في أي وقت.')) ?></p>
        </div>
        <div class="flex items-center gap-2 px-5 py-3 border-t border-ink-200 shrink-0">
          <span id="camp-err" role="alert" class="text-xs text-red-600"></span>
          <button type="button" data-camp-close class="ms-auto btn-ghost"><?= e(t('إلغاء')) ?></button>
          <button type="submit" id="camp-go" class="btn-primary"><?= e(t('ابدأ الحملة')) ?></button>
        </div>
      </form>
    </dialog>

    <!-- الحملات الشغالة -->
    <div id="camp-dock" role="region" aria-label="<?= e(t('الحملات')) ?>" class="hidden fixed bottom-5 start-1/2 -translate-x-1/2 rtl:translate-x-1/2 lg:start-auto lg:end-20 lg:translate-x-0 rtl:lg:translate-x-0 z-40 w-[min(380px,92vw)] rounded-2xl border border-ink-200 bg-white shadow-2xl"></div>
    <script<?= csp_nz() ?>>window.IBX = <?= json_encode(['ws' => (int)ws('id') . '_' . (int)(current_user()['id'] ?? 0), 'platform' => $platform, 'acct' => $acctFilter, 'status' => $status, 'plus' => $next ? '+' : '',
        'partial' => t('تم: %s من %s. %s'), 'offList' => t('منها %s غير ظاهرة في القائمة'), 'noteDel' => t('حذف هذه الملاحظة؟'), 'assigned' => t('تم حفظ الإسناد.'), 'stateSaved' => t('تم حفظ الحالة.'), 'noCamps' => t('لا توجد حملات بعد. حدّد محادثات ثم اضغط «حملة رسائل».'),
        'campAsk' => t('ستُرسل الرسالة إلى %s عميل، واستُبعد %s. هل تبدأ الحملة؟'), 'campMore' => t('تقتصر الحملة على أحدث 1000 محادثة.'), 'start' => t('ابدأ الحملة'), 'archAsk' => t('أرشفة %s محادثة؟'), 'archOne' => t('أرشفة هذه المحادثة؟'), 'arch' => t('أرشفة'), 'go' => t('متابعة'), 'pickWho' => t('اختر المستلمين أولًا: المحادثات المحددة أو كل المحادثات.'), 'busy' => t('%s في حملة أخرى لم تنتهِ، فاستُبعدوا.'), 'olderErr' => t('تعذّر تحميل الرسائل الأقدم. حاول مرة أخرى.'), 'missed' => t('من لم تصلهم ولماذا'), 'missT' => t('من لم تصلهم رسالة «%s»'), 'missSt' => ['failed' => t('فشل'), 'skipped' => t('استُبعد'), 'unsure' => t('غير مؤكدة')], 'againB' => t('أعد إرسال المرفوضة (%s)'), 'missNone' => t('لا أحد: وصلت كل الرسائل.'), 'why' => t('سبب التوقف: %s'), 'skippedL' => t('استُبعد'), 'unsureL' => t('غير مؤكدة'), 'unsureT' => t('انقطع الاتصال أثناء إرسالها، وربما وصلت.'), 'retry' => t('أعد إرسال غير المؤكدة'), 'retryQ' => t('إعادة إرسال %s رسالة غير مؤكدة؟ نبحث أولًا عن كل رسالة في محادثتها ولا نعيد ما وجدناه، لكن قد تصل رسالة مرتين إن تأخر ظهورها.'), 'again' => t('أنشئ حملة أخرى'), 'close' => t('إغلاق'), 'copyFail' => t('تعذّر النسخ. حدّد النص وانسخه يدويًا.'), 'ocrOld' => t('قراءة النص غير متاحة في هذا المتصفح.'),
        'n' => t('%s محادثة'), 'sel' => t('محدد'), 'err' => t('حدثت مشكلة في الاتصال. حاول مرة أخرى.'), 'done' => t('تم: %s'), 'started' => t('بدأت الحملة: %s محادثة'), 'skipped' => t('اتستبعد %s'),
        'campaigns' => t('الحملات'), 'running' => t('شغالة'), 'paused' => t('متوقفة'), 'done2' => t('خلصت'), 'cancelled' => t('اتلغت'), 'pause' => t('إيقاف مؤقت'), 'resume' => t('كمّل'), 'cancel' => t('إلغاء'),
        'sent' => t('أُرسلت'), 'failed' => t('فشل'), 'left' => t('فاضل'), 'eta' => t('حوالي %s دقيقة'), 'confirmCancel' => t('إلغاء الحملة؟ الرسائل التي أُرسلت لن تُستعاد.'), 'pickFirst' => t('حدد محادثة واحدة على الأقل.'), 'confirmAi' => t('سيُحلَّل %s محادثة بالذكاء الاصطناعي (طلب واحد لكل 20 محادثة). هل تتابع؟'), 'ocrRun' => t('بيقرا الصورة...'), 'ocrNone' => t('مالقيناش كلام في الصورة.'), 'ocrCors' => t('لا تسمح المنصة بقراءة هذه الصورة من المتصفح. افتحها واحفظها ثم ارفعها.'), 'copied' => t('اتنسخ'), 'insert' => t('حطه في الرد'), 'copy' => t('نسخ')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script<?= csp_nz() ?>>window.SAVED_REPLIES = <?= json_encode(['cust' => (string)($current['participantName'] ?? ''), 'me' => (string)(current_user()['name'] ?? ''), 'co' => (string)ws('name'), 'vars' => t('متغيرات تُملأ وحدها: {الاسم} اسم العميل، {أنا} اسمك، {الشركة} اسم شركتك.'), 'delQ' => t('حذف هذا الرد المحفوظ نهائيًا؟'), 'canDel' => can('inbox.manage') || is_ws_owner(), 'items' => saved_replies((int)ws('id')), 'manage' => t('إدارة الردود المحفوظة'), 'empty' => t('لا توجد ردود محفوظة. اكتب # ثم اختصارًا جديدًا لإضافة رد.'), 'add' => t('إضافة رد محفوظ'), 'shortcut' => t('الاختصار'), 'body' => t('نص الرد'), 'save' => t('حفظ'), 'swap' => t('استبدل'), 'del' => t('حذف'), 'hint' => t('اكتب # للردود المحفوظة')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/replies.js?v=<?= asset_v('assets/replies.js') ?>"></script>
    <script src="assets/extract.js?v=<?= asset_v('assets/extract.js') ?>"></script>
    <script src="assets/inbox.js?v=<?= asset_v('assets/inbox.js') ?>"></script>
    <link rel="stylesheet" href="assets/voice-wave.css?v=<?= asset_v('assets/voice-wave.css') ?>"><script<?= csp_nz() ?>>window.VWW = <?= json_encode(vw_words('#thread audio', '#thread'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script><script src="assets/voice-wave.js?v=<?= asset_v('assets/voice-wave.js') ?>"></script>
    <?php if (ai_connection() && can('ai.use') && ai_feature_on('reply_btn')): ?><link rel="stylesheet" href="assets/reply-cards.css?v=<?= asset_v('assets/reply-cards.css') ?>"><script<?= csp_nz() ?>>window.RCW = <?= json_encode(rc_words(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script><script src="assets/reply-cards.js?v=<?= asset_v('assets/reply-cards.js') ?>"></script><?php endif; ?>
    <?php if (module_enabled('crm') && can('crm.view')) to_lead_script(); ?>
    <script<?= csp_nz() ?>>window.IBXU = <?= json_encode(['ws' => (int)ws('id') . '_' . (int)(current_user()['id'] ?? 0), 'copyFail' => t('تعذّر النسخ. حدّد النص وانسخه يدويًا.'), 'err' => t('حدثت مشكلة في الاتصال. حاول مرة أخرى.'), 'undo' => t('تراجع'), 'close' => t('إغلاق'), 'prev' => t('النتيجة السابقة'), 'nextHit' => t('النتيجة التالية'), 'near' => t('بقي %s حرف'), 'conv' => $convId, 'archived' => $status === 'archived', 'canAct' => can('inbox.reply') || can('inbox.manage'),
      'chars' => t('حرف'), 'draft' => t('مسودة'), 'draftSaved' => t('المسودة محفوظة'), 'emoji' => t('إيموجي'), 'instant' => t('%s نتيجة في القائمة الحالية · Enter للبحث في كل الرسائل'),
      'copy' => t('نسخ'), 'copied' => t('اتنسخ'), 'quote' => t('اقتباس في الرد'), 'latest' => t('آخر رسالة'), 'newMsgs' => t('%s رسالة جديدة'), 'findPh' => t('ابحث في المحادثة...'), 'findIn' => t('بحث في المحادثة'), 'noHits' => '0',
      'markRead' => t('تعليم كمقروءة'), 'archive' => t('أرشفة'), 'unarchive' => t('أعدها إلى النشطة'), 'doneRead' => t('اتعلمت مقروءة'), 'doneArchive' => t('اتأرشفت'), 'doneUnarchive' => t('رجعت للنشطة'),
      'keysTitle' => t('اختصارات الكيبورد'), 'keys' => [['j k', t('المحادثة التالية / السابقة')], ['r', t('اكتب رد')], ['e', t('أرشفة المحادثة')], ['x', t('تحديد المحادثة')], ['/', t('البحث')], ['Ctrl F', t('بحث جوه المحادثة')], ['g', t('انزل لآخر رسالة')], ['Enter', t('إرسال')], ['Shift Enter', t('سطر جديد')], ['#', t('الردود المحفوظة')], ['?', t('الاختصارات')]]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/inbox-ux.js?v=<?= asset_v('assets/inbox-ux.js') ?>"></script>
    <script<?= csp_nz() ?>>window.MSGU = <?= json_encode(['hello' => t('عندك %s محادثة مفتوحة'), 'sub' => t('ابدأ بالعاجل ونية الشراء، ثم غير المقروء.'), 'urgent' => t('عاجل'), 'intent' => t('نية شراء'), 'unread' => t('غير مقروء'), 'mine' => t('مسندة ليك'),
      'start' => t('ابدأ بالأهم'), 'clear' => t('لا شيء بانتظارك. عمل رائع 👏'), 'nav' => t('للتنقل بين المحادثات'),
      'cHello' => t('%s تعليق على %s منشور'), 'cSub' => t('افتح المنشور الأكثر تعليقات، وردّ على التعليقات التي بلا رد بزر "التالي".'), 'comments' => t('تعليق'), 'leads' => t('عميل محتمل منهم'), 'hot' => t('أكتر منشورات عليها تعليقات'), 'nC' => t('%s تعليق'),
      'next' => t('التالي من غير رد')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/msg-ux.js?v=<?= asset_v('assets/msg-ux.js') ?>"></script>
    <?php if (module_enabled('crm') && can('crm.view')): require_once __DIR__ . '/../partials/lead_popup.php'; ?><?= lead_popup() ?><script src="assets/lead-popup.js?v=<?= asset_v('assets/lead-popup.js') ?>"></script><?php endif; ?>
    <?php
}, ['full' => true]);
