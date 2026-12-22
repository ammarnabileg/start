<?php
/** مهام الذكاء الاصطناعي السريعة (كتابة منشور، اقتراح رد). بترجع JSON. */
$task = (string)($_POST['task'] ?? '');
// عرض صورة من مكتبة الشركة (المجلد مقفول للعامة)
if (($_GET['img'] ?? '') !== '') {
    $f = (string)$_GET['img'];
    $path = hf_lib_dir((int)ws('id')) . '/' . $f;
    if (!hf_lib_valid($f) || !is_file($path) || !can('posts.create')) { http_response_code(404); exit; }
    header('Content-Type: ' . mime_content_type($path));
    header('Cache-Control: private, max-age=86400');
    readfile($path);
    exit;
}
header('Content-Type: application/json; charset=utf-8');
$out = function (array $d, int $code = 200) { http_response_code($code); exit(json_encode($d, JSON_UNESCAPED_UNICODE)); };
// الرد كلمة كلمة: Server-Sent Events. لو stream=1 بنبعت الأجزاء أول بأول
$streaming = !empty($_POST['stream']);
// الخادم (Apache/FPM) لا يسلّم المخرجات قبل نحو 8KB، فنجمع الأجزاء كل ربع ثانية ونحشو كل دفعة بتعليق SSE لتصل فورًا
$sseBuf = ''; $sseAt = 0.0;
$sse = function (array $d) use (&$sseBuf, &$sseAt) {
    $sseBuf .= 'data: ' . json_encode($d, JSON_UNESCAPED_UNICODE) . "\n\n";
    if (isset($d['d']) && count($d) === 1 && microtime(true) - $sseAt < 0.25) return;
    echo $sseBuf, ':', str_repeat(' ', 8200), "\n\n"; $sseBuf = ''; $sseAt = microtime(true); @ob_flush(); @flush();
};
$sseStart = function () {
    header('Content-Type: text/event-stream; charset=utf-8');
    header('Cache-Control: no-cache, no-transform');
    header('X-Accel-Buffering: no'); // Nginx
    @ini_set('zlib.output_compression', '0');
    @ini_set('output_buffering', '0');
    @ini_set('implicit_flush', '1');
    while (ob_get_level() > 0) @ob_end_flush();
    ob_implicit_flush(true);
    echo ':' . str_repeat(' ', 2048) . "\n\n"; // بعض السيرفرات مش بتبعت قبل ما يتجمع حجم معين
    @flush();
};
// بيشغّل ai_chat، ولو streaming بيبعت الأجزاء، وفي الآخر النتيجة الكاملة
$run = function (array $msgs, int $max, string $group, callable $finish) use ($streaming, $sse, $sseStart, $out) {
    if (!$streaming) {
        try { $r = ai_chat($msgs, $max, $group); } catch (Throwable $e) { $out(['error' => $e->getMessage()], 502); }
        $out($finish($r));
    }
    $sseStart();
    try {
        $r = ai_chat($msgs, $max, $group, function ($d) use ($sse) { $sse(['d' => $d]); });
        $sse(['done' => true] + $finish($r));
    } catch (Throwable $e) {
        $sse(['error' => $e->getMessage()]);
    }
    exit;
};
// توليد الصور عن طريق Higgsfield: طلب، وبعدين متابعة الحالة لحد ما تخلص
if (in_array($task, ['image', 'image_status'], true)) {
    if (!ai_feature_on('image')) $out(['error' => t('هذه الميزة متوقفة في الشركة. يمكن تفعيلها من إعدادات الذكاء الاصطناعي.')], 403);
    if (!can('posts.create')) $out(['error' => t('مالكش صلاحية تفتح الصفحة دي. اطلبها من صاحب الشركة.')], 403);
    $hf = connector('higgsfield'); $oa = function_exists('img_provider') && img_provider() !== '';
    $video = $task === 'image' && ($_POST['kind'] ?? '') === 'video';
    // الصور: OpenAI لو مربوط (الأساسي). الفيديو: Higgsfield
    if ($task === 'image' && !$video && $oa) {
        $prompt = mb_substr(trim((string)($_POST['text'] ?? '')), 0, 1500);
        if ($prompt === '') $out(['error' => t('اكتب وصف الصورة أولًا.')], 422);
        $vs = kb_get((int)ws('id'))['visual_style'] ?? []; $style = trim(trim((string)($vs['style'] ?? '')) . ' ' . (trim((string)($vs['colors'] ?? '')) !== '' ? 'Brand colors: ' . $vs['colors'] : ''));
        $ar = (string)($_POST['aspect'] ?? '1:1');
        try { $names = img_generate($prompt . ($style !== '' ? '. Style: ' . $style : ''), $ar, (int)($_POST['count'] ?? 1) === 2 ? 2 : 1); }
        catch (Throwable $e) { $out(['error' => $e->getMessage()], 502); }
        $rid = 'oa-' . bin2hex(random_bytes(8)); $_SESSION['oa_img'][$rid] = $names;
        log_activity('ai.image', img_provider() . ' x' . count($names));
        $out(['id' => $rid, 'ids' => [$rid], 'status' => 'queued', 'provider' => 'openai']);
    }
    if ($task === 'image_status' && strpos((string)($_POST['id'] ?? ''), 'oa-') === 0) {
        $rid = (string)$_POST['id']; $names = $_SESSION['oa_img'][$rid] ?? null; if ($names === null) $out(['error' => t('طلب غير صحيح.')], 400);
        unset($_SESSION['oa_img'][$rid]);
        $out(['status' => 'completed', 'images' => array_map(function ($n) { return ['name' => $n, 'src' => url('ai_task', ['img' => $n]), 'video' => false]; }, $names)]);
    }
    if ($task === 'image' && $video && function_exists('vid_provider') && vid_provider() === 'openrouter') {
        if (!ai_feature_on('video')) $out(['error' => t('هذه الميزة متوقفة في الشركة. يمكن تفعيلها من إعدادات الذكاء الاصطناعي.')], 403);
        if ((string)($_POST['src'] ?? '') !== '') $out(['error' => t('تحويل صورة إلى فيديو غير متاح عبر OpenRouter حاليًا. استخدم وصفًا نصيًا، أو اربط Higgsfield.')], 422);
        $prompt = mb_substr(trim((string)($_POST['text'] ?? '')), 0, 1500); if ($prompt === '') $out(['error' => t('اكتب وصف الفيديو أولًا.')], 422);
        $ar = in_array($_POST['aspect'] ?? '', ['1:1', '4:5', '9:16', '16:9'], true) ? ($_POST['aspect'] === '4:5' ? '3:4' : $_POST['aspect']) : '9:16';
        try { $vid = vid_or_start($prompt, $ar); } catch (Throwable $e) { $out(['error' => $e->getMessage()], 502); }
        $rid = 'orv-' . $vid; $_SESSION['orv'][$rid] = (int)ws('id'); log_activity('ai.video', 'openrouter');
        $out(['id' => $rid, 'ids' => [$rid], 'status' => 'queued', 'provider' => 'openrouter']);
    }
    if ($task === 'image_status' && strpos((string)($_POST['id'] ?? ''), 'orv-') === 0) {
        $rid = (string)$_POST['id']; if (empty($_SESSION['orv'][$rid])) $out(['error' => t('طلب غير صحيح.')], 400);
        if ((int)$_SESSION['orv'][$rid] !== (int)ws('id')) $out(['status' => 'pending', 'error' => t('ارجع إلى مساحة العمل التي بدأت فيها الفيديو لاستلامه.')]); // مايتحفظش في شركة تانية
        try { $r = vid_or_poll(substr($rid, 4)); } catch (Throwable $e) { $out(['error' => $e->getMessage()], 502); }
        if ($r['status'] === 'completed') { unset($_SESSION['orv'][$rid]); $out(['status' => 'completed', 'images' => array_map(function ($n) { return ['name' => $n, 'src' => url('ai_task', ['img' => $n]), 'video' => true]; }, $r['names'])]); }
        if ($r['status'] === 'failed') { unset($_SESSION['orv'][$rid]); $out(['status' => 'failed', 'error' => $r['error'] ?: t('فشل توليد الفيديو. جرّب وصفًا مختلفًا.')]); }
        $out(['status' => 'in_progress']);
    }
    if (!$hf) $out(['error' => $video ? t('توليد الفيديو يحتاج ربط Higgsfield من صفحة التكاملات.') : t('اربط OpenAI (أو Higgsfield) من صفحة التكاملات لتوليد الصور.')], 422);
    $c = $hf['credentials'];
    try {
        if ($task === 'image') {
            $prompt = mb_substr(trim((string)($_POST['text'] ?? '')), 0, 1500);
            if ($prompt === '') $out(['error' => t('اكتب وصف الصورة أولًا.')], 422);
            if ($video && !ai_feature_on('video')) $out(['error' => t('هذه الميزة متوقفة في الشركة. يمكن تفعيلها من إعدادات الذكاء الاصطناعي.')], 403);
            $path = '/' . ltrim(trim((string)($video ? ($c['video_model'] ?? '') : ($c['model'] ?? ''))) ?: ($video ? '/higgsfield/cinema-studio/4.0' : '/higgsfield-ai/soul/v2/standard'), '/');
            if (!preg_match('#^/[\w./-]+$#', $path)) $out(['error' => t('مسار الموديل غير صحيح.')], 422);
            $style = trim((string)($c['style'] ?? ''));
            if ($style === '') { $vs = kb_get((int)ws('id'))['visual_style'] ?? []; $style = trim(trim((string)($vs['style'] ?? '')) . ' ' . (trim((string)($vs['colors'] ?? '')) !== '' ? 'Brand colors: ' . $vs['colors'] : '')); }
            $body = ['prompt' => $prompt . ($style !== '' ? '. Style: ' . $style : '')];
            if ($video && ($src = (string)($_POST['src'] ?? '')) !== '') {
                $meta = hf_lib_valid($src) ? json_decode((string)@file_get_contents(hf_lib_dir((int)ws('id')) . '/' . $src . '.json'), true) : null;
                if ($meta && ($meta['provider'] ?? '') === 'openai') $out(['error' => t('تحويل صور OpenAI إلى فيديو غير متاح: Higgsfield يحتاج رابطًا عامًا للصورة.')], 422);
                if (!$meta || time() - (int)$meta['t'] > 6.5 * 86400) $out(['error' => t('يمكن تحويل الصور المولّدة خلال آخر 7 أيام فقط.')], 422);
                $body['image_urls'] = [$meta['src']];
            }
            $ar = (string)($_POST['aspect'] ?? '');
            if (in_array($ar, ['1:1', '4:5', '9:16', '16:9'], true)) $body['aspect_ratio'] = $ar;
            $ids = [];
            for ($k = 0; $k < ((int)($_POST['count'] ?? 1) === 2 ? 2 : 1); $k++) {
                $r = hf_request($c, 'POST', $path, $body);
                $id = (string)($r['request_id'] ?? '');
                if ($id === '') throw new Exception(t('لم يرجع Higgsfield رقم الطلب.'));
                $_SESSION['hf_req'][$id] = 1;
                $ids[] = $id;
            }
            log_activity('ai.image', $path . ' x' . count($ids));
            $out(['id' => $ids[0], 'ids' => $ids, 'status' => 'queued']);
        }
        $id = (string)($_POST['id'] ?? '');
        if (!preg_match('/^[\w-]{8,80}$/', $id) || empty($_SESSION['hf_req'][$id])) $out(['error' => t('طلب غير صحيح.')], 400);
        $r = hf_request($c, 'GET', '/requests/' . $id . '/status');
        $st = (string)($r['status'] ?? '');
        if ($st === 'completed') {
            $urls = array_values(array_filter(array_map(function ($i) { return (string)($i['url'] ?? ''); }, $r['images'] ?? [])));
            if (!empty($r['video']['url'])) $urls[] = (string)$r['video']['url'];
            unset($_SESSION['hf_req'][$id]);
            // بنحفظها في مكتبة الشركة على طول، لأن روابط Higgsfield بتنتهي بعد 7 أيام
            $lib = [];
            foreach ($urls as $u) { $n = hf_lib_save((int)ws('id'), $u); if ($n) $lib[] = $n; }
            $out(['status' => 'completed', 'images' => array_map(function ($n) { return ['name' => $n, 'src' => url('ai_task', ['img' => $n]), 'video' => substr($n, -4) === '.mp4']; }, $lib)]);
        }
        if (in_array($st, ['failed', 'nsfw', 'canceled'], true)) {
            unset($_SESSION['hf_req'][$id]);
            $out(['status' => $st, 'error' => $st === 'nsfw' ? t('رفض Higgsfield الوصف لأنه مخالف لسياسة المحتوى.') : t('فشل توليد الصورة. جرّب وصفًا مختلفًا.')]);
        }
        $out(['status' => $st ?: 'queued']);
    } catch (Throwable $e) {
        $out(['error' => $e->getMessage()], 502);
    }
}

// المكالمات: ملخص ومهام، أو تقييم جودة (بموافقة الموظفين)
if ($task === 'call') {
    if (!ai_feature_on('calls')) $out(['error' => t('هذه الميزة متوقفة في الشركة. يمكن تفعيلها من إعدادات الذكاء الاصطناعي.')], 403);
    if (!can('phone.view')) $out(['error' => t('مالكش صلاحية تفتح الصفحة دي. اطلبها من صاحب الشركة.')], 403);
    $mode = ($_POST['mode'] ?? '') === 'score' ? 'score' : 'summary';
    if ($mode === 'score' && setting('ai_call_consent_' . (int)ws('id'), '0') !== '1') $out(['error' => t('تقييم المكالمات يحتاج تأكيد مالك الشركة بموافقة الموظفين (من إعدادات الذكاء الاصطناعي).')], 403);
    $z = zernio_or_null($err);
    if (!$z) $out(['error' => $err ?: t('طلب غير صحيح.')], 422);
    try {
        $tr = ai_call_transcript($z, (string)($_POST['id'] ?? ''));
        $lang = lang() === 'ar' ? 'Arabic' : 'English';
        $sys = $mode === 'summary'
            ? "Summarize this phone call in $lang: 3-5 bullet summary, then 'Action items' with who should do what and when (e.g. send a quote tomorrow), then customer sentiment in one word. Only from the transcript."
            : "Evaluate the agent's handling of this call in $lang, fairly and constructively: score out of 10 for greeting, understanding the need, accuracy, politeness, and closing; then 2 strengths and 2 concrete improvements. Base it only on the transcript; note if it is too short to judge.";
        $r = ai_chat([['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => mb_substr($tr, 0, 30000)]], 900, 'analyze');
        $out(['html' => ai_render($r['text']), 'text' => $r['text'], 'model' => $r['model'], 'cost' => $r['cost'] ?? null]);
    } catch (Throwable $e) {
        $out(['error' => $e->getMessage()], 502);
    }
}

// تصنيف المحادثات دلوقتي (بدل ما تستنى التشغيل الدوري)
if ($task === 'classify_now') {
    if (!ai_feature_on('classify_btn')) $out(['error' => t('هذه الميزة متوقفة في الشركة. يمكن تفعيلها من إعدادات الذكاء الاصطناعي.')], 403);
    if (!can('inbox.reply') && !can('inbox.manage')) $out(['error' => t('مالكش صلاحية تفتح الصفحة دي. اطلبها من صاحب الشركة.')], 403);
    try {
        $out(['ok' => true, 'count' => ai_classify_conversations((int)ws('id'))]);
    } catch (Throwable $e) {
        $out(['error' => $e->getMessage()], 502);
    }
}

// لوحة <svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l1.9 4.6L18.5 9l-4.6 1.9L12 15.5l-1.9-4.6L5.5 9l4.6-1.4zM19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/></svg> الجانبية: محادثة واحدة على مستوى المنصة، فاكرة الصفحة اللي المستخدم فيها
if (in_array($task, ['chat', 'chat_clear', 'chat_log', 'chat_list', 'chat_open', 'chat_del'], true)) {
    $wid = (int)ws('id');
    // المحادثات محفوظة في قاعدة البيانات لكل مستخدم (بدل الجلسة)، مع قائمة بالمحادثات السابقة
    $cpUid = (int)(current_user()['id'] ?? 0);
    if (setting('copilot_db_v1', '') !== '1') {
        db()->exec("CREATE TABLE IF NOT EXISTS copilot_convs (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL, title VARCHAR(120) NOT NULL DEFAULT '', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX wu (workspace_id, user_id, updated_at)) DEFAULT CHARSET=utf8mb4");
        db()->exec("CREATE TABLE IF NOT EXISTS copilot_msgs (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, conv_id INT UNSIGNED NOT NULL, role VARCHAR(10) NOT NULL, content MEDIUMTEXT NOT NULL, meta VARCHAR(160) NULL, label VARCHAR(120) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX c (conv_id, id)) DEFAULT CHARSET=utf8mb4");
        save_setting('copilot_db_v1', '1');
    }
    $cpConv = function (bool $create = false) use ($wid, $cpUid) {
        $id = (int)($_SESSION['cp_conv'][$wid] ?? 0);
        if ($id) { $st = db()->prepare('SELECT id FROM copilot_convs WHERE id = ? AND workspace_id = ? AND user_id = ?'); $st->execute([$id, $wid, $cpUid]); $id = (int)$st->fetchColumn(); }
        if (!$id && !$create) { $st = db()->prepare('SELECT id FROM copilot_convs WHERE workspace_id = ? AND user_id = ? AND updated_at > DATE_SUB(NOW(), INTERVAL 12 HOUR) ORDER BY updated_at DESC LIMIT 1'); $st->execute([$wid, $cpUid]); $id = (int)$st->fetchColumn(); }
        if (!$id && $create) { db()->prepare('INSERT INTO copilot_convs (workspace_id, user_id) VALUES (?, ?)')->execute([$wid, $cpUid]); $id = (int)db()->lastInsertId(); }
        if ($id) $_SESSION['cp_conv'][$wid] = $id;
        return $id;
    };
    $cpItems = function (int $cid) {
        if (!$cid) return [];
        $st = db()->prepare('SELECT role, content, meta, label FROM copilot_msgs WHERE conv_id = ? ORDER BY id'); $st->execute([$cid]);
        return array_map(function ($h) { return ['role' => $h['role'], 'html' => $h['role'] === 'assistant' ? ai_render($h['content']) : nl2br(e($h['content'])), 'meta' => (string)$h['meta'], 'label' => (string)$h['label']]; }, $st->fetchAll());
    };
    if ($task === 'chat_list') {
        $st = db()->prepare('SELECT c.id, c.title, c.updated_at, (SELECT COUNT(*) FROM copilot_msgs m WHERE m.conv_id = c.id) n FROM copilot_convs c WHERE c.workspace_id = ? AND c.user_id = ? ORDER BY c.updated_at DESC LIMIT 60'); $st->execute([$wid, $cpUid]);
        $cur = (int)($_SESSION['cp_conv'][$wid] ?? 0);
        $out(['items' => array_values(array_map(function ($c) use ($cur) { return ['id' => (int)$c['id'], 'title' => (string)$c['title'] ?: t('محادثة بلا عنوان'), 'when' => date('Y-m-d H:i', strtotime((string)$c['updated_at'])), 'n' => (int)$c['n'], 'cur' => (int)$c['id'] === $cur]; }, array_filter($st->fetchAll(), function ($c) { return (int)$c['n'] > 0; })))]);
    }
    if ($task === 'chat_open') {
        $id = (int)($_POST['id'] ?? 0); $st = db()->prepare('SELECT id FROM copilot_convs WHERE id = ? AND workspace_id = ? AND user_id = ?'); $st->execute([$id, $wid, $cpUid]);
        if (!$st->fetchColumn()) $out(['error' => t('طلب غير صحيح.')], 404);
        $_SESSION['cp_conv'][$wid] = $id; $out(['items' => $cpItems($id)]);
    }
    if ($task === 'chat_del') {
        $id = (int)($_POST['id'] ?? 0); $st = db()->prepare('DELETE FROM copilot_convs WHERE id = ? AND workspace_id = ? AND user_id = ?'); $st->execute([$id, $wid, $cpUid]);
        if ($st->rowCount()) db()->prepare('DELETE FROM copilot_msgs WHERE conv_id = ?')->execute([$id]);
        if ((int)($_SESSION['cp_conv'][$wid] ?? 0) === $id) unset($_SESSION['cp_conv'][$wid]);
        $out(['ok' => true]);
    }
    $hist = &$_SESSION['copilot'][$wid];
    if (!is_array($hist)) $hist = [];
    if ($task === 'chat_clear') { $hist = []; unset($_SESSION['ai_ctx'][$wid], $_SESSION['ai_ctx'][$wid . 'x']); $_SESSION['cp_conv'][$wid] = 0; $out(['ok' => true]); }
    if ($task === 'chat_log') { $out(['items' => $cpItems(isset($_SESSION['cp_conv'][$wid]) && !$_SESSION['cp_conv'][$wid] ? 0 : $cpConv())]); }
    if (!ai_feature_on('assistant')) $out(['error' => t('هذه الميزة متوقفة في الشركة. يمكن تفعيلها من إعدادات الذكاء الاصطناعي.')], 403);
    $q = mb_substr(trim((string)($_POST['message'] ?? '')), 0, 2000);
    if ($q === '') $out(['error' => t('اكتب سؤالك الأول.')], 422);
    $pageName = mb_substr(trim((string)($_POST['page_title'] ?? '')), 0, 80);
    $pageText = mb_substr(trim((string)($_POST['page'] ?? '')), 0, 6000);
    $lang = lang() === 'ar' ? 'Arabic (Modern Standard Arabic)' : 'English';
    $system = "You are the AI copilot inside a social media management app for the company \"" . ws('name') . "\". "
        . "You can answer about the company's data (DATA), about what is on the user's current page (PAGE, if provided), and how to use the app (MENU). "
        . "Never invent numbers; if something isn't in the data, say so briefly and suggest where to look. "
        . "Be concise and practical: short paragraphs or bullets, concrete numbers, 1-3 actionable recommendations when useful. "
        . "When the user asks you to write something (post, reply, message), write it ready to copy. "
        . "Best-time hours are UTC; convert to " . site_timezone() . ". Reply in $lang."
        . "\n\nCURRENT PAGE: " . ($pageName ?: '-')
        . "\n\nMENU:\n" . implode("\n", array_map(function ($g) { return '- ' . ($g['section'] ? $g['section'] . ' › ' : '') . $g['label'] . (!empty($g['tabs']) ? ': ' . implode(', ', array_values($g['tabs'])) : ''); }, nav_items()))
        . "\n\nDATA:\n" . assistant_context() . ($pageText !== '' ? "\n\nPAGE:\n" . $pageText : '');
    // أدوات MCP بصلاحيات المستخدم الحالي: يقرأ وينفّذ على المنصة فعليًا
    $scope = copilot_scope();
    $system .= "\n\nTOOLS: You can act on the platform with these tools (only those this user may use; permission level: $scope): " . copilot_tools_json()
        . "\nTo call a tool reply with JSON only: {\"tool\":\"name\",\"args\":{...}}. For the final answer reply with JSON only: {\"reply\":\"markdown text\"}. "
        . "Today is " . date('Y-m-d') . ". For any question about numbers, status or records, call a tool first and answer with the real result; prefer tools over DATA when DATA lacks detail. "
        . "For actions that change data (write/publish/delete/spend), do them only when the user clearly asked, and confirm what you did. If a tool returns a permission error, explain it.";
    $msgs = [['role' => 'system', 'content' => $system]];
    $cid = $cpConv(true);
    $st = db()->prepare('SELECT role, content FROM (SELECT id, role, content FROM copilot_msgs WHERE conv_id = ? ORDER BY id DESC LIMIT 10) x ORDER BY id'); $st->execute([$cid]);
    foreach ($st->fetchAll() as $h) $msgs[] = ['role' => $h['role'], 'content' => mb_substr((string)$h['content'], 0, 4000)];
    $msgs[] = ['role' => 'user', 'content' => $q];
    unset($hist);
    $finish = function ($r) use ($q, $wid, $cid) {
        $meta = $r['model'] . (isset($r['cost']) && $r['cost'] !== null ? ' · $' . rtrim(rtrim(number_format((float)$r['cost'], 5), '0'), '.') : '');
        $ins = db()->prepare('INSERT INTO copilot_msgs (conv_id, role, content, meta) VALUES (?, ?, ?, ?)');
        $ins->execute([$cid, 'user', $q, null]); $ins->execute([$cid, 'assistant', (string)$r['text'], mb_substr($meta, 0, 160)]);
        db()->prepare("UPDATE copilot_convs SET updated_at = NOW(), title = IF(title = '', ?, title) WHERE id = ?")->execute([mb_substr(preg_replace('/\s+/u', ' ', $q), 0, 110), $cid]);
        return ['html' => ai_render($r['text']), 'text' => $r['text'], 'meta' => $meta];
    };
    if ($streaming) { $sseStart(); $sse(['s' => t('يفكر…')]); }
    $onStep = $streaming ? function ($tool) use ($sse) { $sse(['s' => copilot_tool_label($tool)]); } : null;
    try { $r = copilot_agent($msgs, $scope, $onStep); } catch (Throwable $e) { if ($streaming) { $sse(['error' => $e->getMessage()]); exit; } $out(['error' => $e->getMessage()], 502); }
    if ($streaming) { // الرد النهائي كلمة كلمة
        foreach (preg_split('/(?<=\s)/u', (string)$r['text']) as $w) { if ($w === '') continue; $sse(['d' => $w]); usleep(18000); }
        $sse(['done' => true] + $finish($r)); exit;
    }
    $out($finish($r));
}

// تحليلات من بيانات الشركة
if ($task === 'insight') {
    $all = ai_insights();
    $key = (string)($_POST['insight'] ?? '');
    if (!isset($all[$key])) $out(['error' => t('طلب غير صحيح.')], 400);
    if (!ai_feature_on($key)) $out(['error' => t('هذه الميزة متوقفة في الشركة. يمكن تفعيلها من إعدادات الذكاء الاصطناعي.')], 403);
    $in = $all[$key];
    $extra = mb_substr(trim((string)($_POST['text'] ?? '')), 0, 6000);
    if (!empty($in['input']) && $extra === '' && empty($in['optional'])) $out(['error' => t('اكتب المطلوب أولًا.')], 422);
    if (!can('analytics.view') && $in['group'] === 'analyze') $out(['error' => t('مالكش صلاحية تفتح الصفحة دي. اطلبها من صاحب الشركة.')], 403);
    $sys = strtr($in['sys'], ['{lang}' => lang() === 'ar' ? 'Arabic (Modern Standard Arabic)' : 'English', '{tz}' => site_timezone()]) . ' The business is "' . ws('name') . '".';
    if (!empty($in['admin']) && !is_admin()) $out(['error' => t('مالكش صلاحية تفتح الصفحة دي. اطلبها من صاحب الشركة.')], 403);
    $user = empty($in['nodata']) ? "DATA:\n" . assistant_context(true) : '';
    if (!empty($in['page'])) $user .= "\n\nPAGE:\n" . mb_substr(trim((string)($_POST['page'] ?? '')), 0, 8000);
    if (!empty($in['perms'])) { $pl = []; foreach (permission_catalog() as $g => $items) foreach ($items as $k => $l) $pl[] = "$g / $l"; $user .= "\n\nPERMISSIONS:\n" . implode("\n", $pl); }
    if (!empty($in['nav'])) { $nl = []; foreach (nav_items() as $g) { $nl[] = '- ' . ($g['section'] ? $g['section'] . ' › ' : '') . ($g['label'] ?? '') . (!empty($g['tabs']) ? ': ' . implode(', ', array_values($g['tabs'])) : ''); } $user .= "\n\nMENU:\n" . implode("\n", $nl); }
    if (!empty($in['admin'])) $user .= "\n\nPLATFORM:\n" . ai_admin_context();
    $user .= $extra !== '' ? "\n\nUSER REQUEST:\n" . $extra : '';
    if ($streaming && empty($in['csv'])) {
        $run([['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => $user]], 1200, $in['group'], function ($r) use ($in, $extra) {
            $text = trim($r['text']);
            $meta = $r['model'] . (isset($r['cost']) && $r['cost'] !== null ? ' · $' . rtrim(rtrim(number_format((float)$r['cost'], 5), '0'), '.') : '');
            $h = &$_SESSION['copilot'][(int)ws('id')]; if (!is_array($h)) $h = [];
            $h[] = ['role' => 'user', 'content' => $in['label'] . ($extra !== '' ? "\n" . mb_substr($extra, 0, 300) : ''), 'label' => 1, 't' => time()];
            $h[] = ['role' => 'assistant', 'content' => $text, 'meta' => $meta, 't' => time()];
            $h = array_slice($h, -30);
            return ['html' => ai_render($text), 'text' => $text, 'meta' => $meta];
        });
    }
    try {
        $r = ai_chat([['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => $user]], !empty($in['csv']) ? 2500 : 1200, $in['group']);
        $text = trim($r['text']);
        if (!empty($in['csv'])) {
            $text = trim(preg_replace('/^```\w*\s*|```\s*$/m', '', $text));
            $out(['csv' => $text, 'rows' => max(0, count(array_filter(explode("\n", $text))) - 1), 'model' => $r['model'], 'cost' => $r['cost'] ?? null]);
        }
        $meta = $r['model'] . (isset($r['cost']) && $r['cost'] !== null ? ' · $' . rtrim(rtrim(number_format((float)$r['cost'], 5), '0'), '.') : '');
        $h = &$_SESSION['copilot'][(int)ws('id')]; if (!is_array($h)) $h = [];
        $h[] = ['role' => 'user', 'content' => $in['label'] . ($extra !== '' ? "\n" . mb_substr($extra, 0, 300) : ''), 'label' => 1, 't' => time()];
        $h[] = ['role' => 'assistant', 'content' => $text, 'meta' => $meta, 't' => time()];
        $h = array_slice($h, -30);
        $out(['html' => ai_render($text), 'text' => $text, 'model' => $r['model'], 'cost' => $r['cost'] ?? null, 'meta' => $meta]);
    } catch (Throwable $e) {
        $out(['error' => $e->getMessage()], 502);
    }
}

// أوامر جاهزة (<svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l1.9 4.6L18.5 9l-4.6 1.9L12 15.5l-1.9-4.6L5.5 9l4.6-1.4zM19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/></svg>): تحسين، هاشتاجات، نبرة، تلخيص، تصنيف...
if ($task === 'preset') {
    $presets = ai_presets();
    $key = (string)($_POST['preset'] ?? '');
    if (!isset($presets[$key])) $out(['error' => t('طلب غير صحيح.')], 400);
    if (!ai_feature_on($key)) $out(['error' => t('هذه الميزة متوقفة في الشركة. يمكن تفعيلها من إعدادات الذكاء الاصطناعي.')], 403);
    $pr = $presets[$key];
    $text = mb_substr(trim((string)($_POST['text'] ?? '')), 0, 4000);
    $ctx = mb_substr(trim((string)($_POST['context'] ?? '')), -5000);
    if ($pr['needs'] === 'text' && $text === '') $out(['error' => t('اكتب النص أولًا.')], 422);
    if ($pr['needs'] === 'context' && $ctx === '') $out(['error' => t('لا يوجد محتوى لتحليله.')], 422);
    $img = (string)($_POST['image'] ?? '');
    if ($pr['needs'] === 'image') {
        if (!ai_feature_on('vision')) $out(['error' => t('هذه الميزة متوقفة في الشركة. يمكن تفعيلها من إعدادات الذكاء الاصطناعي.')], 403);
        if (!preg_match('#^data:image/(jpeg|png|webp);base64,[A-Za-z0-9+/=]+$#', $img) || strlen($img) > 3 * 1048576) $out(['error' => t('اختر صورة أولًا (أقل من 2 ميجا).')], 422);
    }
    $sys = str_replace('{lang}', lang() === 'ar' ? 'Arabic' : 'English', $pr['sys']) . ' The business is "' . ws('name') . '".';
    // لغة المنشور الأصلي تغلب: قاعدة المعرفة غالبًا بالعربي وبتشد الموديل للعربي حتى لو المنشور إنجليزي
    if ($pr['group'] === 'compose' && !in_array($key, ['translate_en', 'translate_ar', 'img_prompt', 'alt_text'], true) && ($lk = ai_text_lang($text)) !== '')
        $sys .= "\n\nLANGUAGE RULE (highest priority): the user's text is in {$lk}. Write the whole output in {$lk} only" . ($lk === 'Arabic' ? ', in the same dialect as the text' : '') . ', even if the knowledge base or business name is in another language.';
    $user = $pr['needs'] === 'context' ? "Content:\n" . $ctx . ($text !== '' ? "\n\nCurrent draft:\n" . $text : '') : ($text !== '' ? ($pr['needs'] === 'any' && $ctx !== '' ? "Context:\n" . $ctx . "\n\nDraft:\n" . $text : $text) : $ctx); // المسودة مابتلغيش السياق
    try {
        $userMsg = $pr['needs'] === 'image' ? ['role' => 'user', 'content' => [['type' => 'text', 'text' => $text !== '' ? "Draft text:\n" . $text : 'Image:'], ['type' => 'image_url', 'image_url' => ['url' => $img]]]] : ['role' => 'user', 'content' => $user];
        if ($streaming) {
            $run([['role' => 'system', 'content' => str_replace('{lang}', lang() === 'ar' ? 'Arabic' : 'English', $sys)], $userMsg], (int)(ai_tasks()[$pr['group']]['max'] ?? 700), $pr['group'], function ($r) use ($pr) {
                return ['text' => $pr['mode'] === 'show' ? trim($r['text']) : trim($r['text'], " \n\"'«»"), 'mode' => $pr['mode'], 'model' => $r['model'], 'cost' => $r['cost'] ?? null];
            });
        }
        $r = ai_chat([['role' => 'system', 'content' => str_replace('{lang}', lang() === 'ar' ? 'Arabic' : 'English', $sys)], $userMsg], (int)(ai_tasks()[$pr['group']]['max'] ?? 700), $pr['group']);
        $out(['text' => $pr['mode'] === 'show' ? trim($r['text']) : trim($r['text'], " \n\"'«»"), 'mode' => $pr['mode'], 'model' => $r['model'], 'cost' => $r['cost'] ?? null]);
    } catch (Throwable $e) {
        $out(['error' => $e->getMessage()], 502);
    }
}

if ($task === 'reply' && !ai_feature_on('reply_btn')) $out(['error' => t('هذه الميزة متوقفة في الشركة. يمكن تفعيلها من إعدادات الذكاء الاصطناعي.')], 403);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !in_array($task, ['compose', 'reply'], true)) $out(['error' => t('طلب غير صحيح.')], 400);
if ($task === 'compose' && !can('posts.create')) $out(['error' => t('مالكش صلاحية تفتح الصفحة دي. اطلبها من صاحب الشركة.')], 403);
if ($task === 'reply' && !can('inbox.reply') && !can('comments.reply')) $out(['error' => t('مالكش صلاحية تفتح الصفحة دي. اطلبها من صاحب الشركة.')], 403);

$text = mb_substr(trim((string)($_POST['text'] ?? '')), 0, 3000);
$ctx = mb_substr(trim((string)($_POST['context'] ?? '')), -3000);
$lang = lang() === 'ar' ? 'Arabic' : 'English';
$brand = (string)ws('name');

if ($task === 'compose') {
    if ($text === '') $out(['error' => t('اكتب فكرة المنشور أو مسودة الأول.')], 422);
    $sys = "You are a social media copywriter for \"$brand\". Write in the same language as the user's text (default $lang). "
        . "If the text is a short idea, write a ready-to-publish post from it. If it's a draft, improve it while keeping its meaning and facts. "
        . "Keep it concise, natural, with at most 3 relevant hashtags and no more than 2 emojis. Return ONLY the post text, no quotes or explanations.";
    if (($lk = ai_text_lang($text)) !== '') $sys .= "\n\nLANGUAGE RULE (highest priority): the user's text is in {$lk}. Write the whole output in {$lk} only, even if the knowledge base is in another language.";
    $msgs = [['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => $text]];
} else {
    if ($ctx === '') $out(['error' => t('مفيش محادثة نقترح رد عليها.')], 422);
    $sys = "You are a customer support agent for \"$brand\". Read the conversation and write ONE short, polite, helpful reply to the customer's latest message, "
        . "in the same language and dialect the customer uses. Never invent prices, policies or promises; if information is missing, ask a brief follow-up question. "
        . "Return ONLY the reply text.";
    $msgs = [['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => "Conversation:\n" . $ctx . ($text !== '' ? "\n\nDraft to improve:\n" . $text : '')]];
}
try {
    $r = ai_chat($msgs, ai_tasks()[$task]['max'], $task);
    log_activity('ai.' . $task, $r['model'] . ' · ' . (int)($r['usage']['total_tokens'] ?? 0) . ' tokens');
    $out(['text' => trim($r['text'], " \n\"'«»"), 'model' => $r['model']]);
} catch (Throwable $e) {
    $out(['error' => $e->getMessage()], 502);
}
