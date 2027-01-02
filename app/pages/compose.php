<?php
/** وقت بصيغة 12 ساعة بلغة الواجهة (ص/م بالعربية) */
/** خطأ الذكاء الاصطناعي للمستخدم: الرسائل المكتوبة له تُعرض، والتقنية تُسجَّل وحدها */
function cp_ai_err(Throwable $e): string
{
    $m = $e->getMessage(); if (!($e instanceof PDOException || $e instanceof Error) && $m !== '' && (lang() !== 'ar' || preg_match('/\p{Arabic}/u', $m))) return $m;
    error_log('compose ai: ' . $m); return t('تعذّر إكمال الطلب الآن. حاول مرة أخرى بعد قليل.');
}
function cp_hm(DateTimeInterface $d, string $pre = ''): string { $s = $d->format($pre . 'h:i A'); return lang() === 'ar' ? strtr($s, ['AM' => 'ص', 'PM' => 'م']) : $s; }
/** موعد من حقل التاريخ بتوقيت الشركة. يوم غير موجود (31 فبراير) يعيد null ولا ينتقل إلى يوم آخر */
function cp_when(string $s): ?DateTime { $d = DateTime::createFromFormat('Y-m-d\TH:i', $s, new DateTimeZone(site_timezone())); return $d && $d->format('Y-m-d\TH:i') === $s ? $d : null; }
/** رسالة الخطأ في موعد إضافي، أو null إن كان صالحًا */
function cp_extra_err(string $s): ?string
{
    $d = cp_when($s); $v = str_replace('T', ' ', $s); if (!$d) return t('الموعد الإضافي %s غير موجود في التقويم. اختر تاريخًا صحيحًا.', $v);
    if ($d > new DateTime('+5 years')) return t('الموعد الإضافي %s بعيد جدًّا. اختر موعدًا خلال خمس سنوات.', $v);
    return $d < new DateTime('now') ? t('الميعاد الإضافي %s فات.', $v) : null;
}
$err = null;
$z = zernio_or_null($err);
$fxd = getenv('UI_FIXTURES');
if ($fxd && is_file($fxd . '/compose_fake_z.php')) $z = require $fxd . '/compose_fake_z.php'; // اختبارات بس: مفيش نشر حقيقي
// #6: لينك → منشور. بنقرا عنوان ووصف وصورة الصفحة (og) من غير AI. محمي من الروابط الداخلية (SSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'from_link') {
    header('Content-Type: application/json; charset=utf-8');
    $J = function ($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
    $u = trim((string)($_POST['url'] ?? ''));
    if (!preg_match('~^https?://~i', $u)) $J(['ok' => false, 'error' => t('اكتب رابط يبدأ بـ https://')]);
    // safe_fetch: بيمنع العناوين الداخلية وبيفحص كل تحويل وبيثبت الـ IP (ضد DNS rebinding)
    $r = safe_fetch($u, ['max' => 400000, 'accept' => '~html~i', 'ua' => 'Mozilla/5.0 (compatible; LinkPreview)']);
    if (!empty($r['err'])) $J(['ok' => false, 'error' => $r['err']]);
    $html = (string)$r['body'];
    $html = mb_substr($html, 0, 400000);
    // كل وسم meta يُقرأ وحده، والمحتوى ينتهي عند علامة الاقتباس التي بدأ بها (عنوان فيه ' لا يُقطع)
    $metaAll = []; if (preg_match_all('~<meta\b[^>]*>~i', $html, $mt)) foreach ($mt[0] as $tg) { if (preg_match('~\b(?:property|name)\s*=\s*(["\'])(.*?)\1~is', $tg, $mn) && preg_match('~\bcontent\s*=\s*(["\'])(.*?)\1~is', $tg, $mc)) { $k = strtolower(trim($mn[2])); if (!isset($metaAll[$k])) $metaAll[$k] = trim(html_entity_decode($mc[2], ENT_QUOTES, 'UTF-8')); } }
    $meta = function ($names) use ($metaAll) { foreach ($names as $n) if (($metaAll[$n] ?? '') !== '') return $metaAll[$n]; return ''; };
    $title = $meta(['og:title', 'twitter:title']) ?: (preg_match('~<title[^>]*>(.*?)</title>~is', $html, $m) ? trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8')) : '');
    $desc = $meta(['og:description', 'description', 'twitter:description']);
    $img = $meta(['og:image', 'twitter:image']);
    if ($img !== '' && !preg_match('~^https?://~i', $img)) $img = '';
    if ($title === '' && $desc === '') $J(['ok' => false, 'error' => t('الصفحة دي مافيهاش عنوان أو وصف نقدر نستخدمه.')]);
    $text = trim(mb_substr($title, 0, 200) . "\n\n" . mb_substr($desc, 0, 600) . "\n\n" . $u);
    // صورة الصفحة بتنزل مكتبة الوسائط وبتتحط في المنشور (لحد 5 ميجا، صور بس)
    $lib = null;
    if ($img !== '' && function_exists('media_store_path')) {
        try {
            $ri = safe_fetch($img, ['max' => 5 * 1024 * 1024, 'file' => true, 'ua' => 'Mozilla/5.0 (compatible; LinkPreview)', 'headers' => []]);
            if (!empty($ri['err'])) throw new RuntimeException($ri['err']);
            $tmp = $ri['file'];
            $mime = (string)(mime_content_type($tmp) ?: '');
            if (filesize($tmp) > 0 && preg_match('~^image/(jpeg|png|webp|gif)$~', $mime)) $lib = media_store_path((int)ws('id'), $tmp, basename((string)parse_url($img, PHP_URL_PATH)) ?: 'link.jpg', $mime, t('من لينكات'));
            @unlink($tmp);
        } catch (Throwable $e) { $lib = null; }
    }
    $J(['ok' => true, 'text' => $text, 'image' => $img, 'lib' => $lib]);
}
// اسحب منشورًا من مخزون المحتوى (المنشورات الجاهزة) داخل المحرّر
// رفع مباشر للفيديو (وأي ملف كبير) على تخزين خدمة النشر، من غير ما يعدّي على سيرفرنا (يتخطّى حد رفع PHP)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'presign') {
    header('Content-Type: application/json; charset=utf-8');
    $J = function ($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; };
    if (!can('posts.create')) $J(['ok' => false, 'error' => t('مالكش صلاحية.')]);
    $z = zernio_or_null($e2); if (!$z) $J(['ok' => false, 'error' => t('خدمة النشر غير متصلة.')]);
    $fn = mb_substr(preg_replace('/[\r\n]+/', '', (string)($_POST['filename'] ?? 'video.mp4')), 0, 180) ?: 'video.mp4';
    $mime = (string)($_POST['mime'] ?? 'application/octet-stream'); if (!preg_match('~^[\w.+-]+/[\w.+-]+$~', $mime)) $mime = 'application/octet-stream';
    $size = max(0, (int)($_POST['size'] ?? 0));
    // نفس قيود المسار المجزّأ: صور وفيديو وPDF فقط، وحتى 1 جيجا
    if (!preg_match('~^image/(jpeg|png|webp|gif)$~', $mime) && !in_array($mime, ['video/mp4', 'video/quicktime', 'video/webm', 'video/x-m4v', 'application/pdf'], true)) $J(['ok' => false, 'error' => strpos($mime, 'video/') === 0 ? t('صيغة الفيديو غير مدعومة. استخدم MP4 أو MOV أو WebM.') : t('نوع الملف غير مدعوم.'), 'final' => true]);
    if ($size > 1024 * 1024 * 1024) $J(['ok' => false, 'error' => t('الملف أكبر من الحد (1 جيجا).'), 'final' => true]);
    try {
        $r = $z->request('POST', '/v1/media/presign', [], ['filename' => $fn, 'contentType' => $mime, 'size' => $size]);
        if (empty($r['uploadUrl']) || empty($r['publicUrl'])) $J(['ok' => false, 'error' => t('خدمة النشر لم ترجع رابط رفع.')]);
        $J(['ok' => true, 'uploadUrl' => $r['uploadUrl'], 'publicUrl' => $r['publicUrl'], 'mime' => $mime]);
    } catch (Throwable $ex) { $J(['ok' => false, 'error' => function_exists('pub_err_text') ? pub_err_text($ex->getMessage()) : $ex->getMessage()]); }
}
// رفع مجزّأ (fallback): كل قطعة أقل من حد PHP، السيرفر يجمّعها ثم يرفع الملف الكامل على زرنيو
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'chunk') {
    header('Content-Type: application/json; charset=utf-8');
    $J = function ($a, $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; };
    if (!can('posts.create')) $J(['ok' => false, 'error' => t('مالكش صلاحية.')], 403);
    $ck = cp_chunk_take(); if (isset($ck['error'])) $J(['ok' => false, 'error' => $ck['error']], $ck['code']); if (!$ck['file']) $J(['ok' => true, 'done' => false]);
    $full = $ck['file']; $clean = function () use ($full) { @unlink($full); };
    // فحص نوع الملف فعليًا على السيرفر (مش بس كلام العميل) - يمنع رفع أي نوع لتخزين النشر
    $realMime = function_exists('finfo_open') ? (@finfo_file(finfo_open(FILEINFO_MIME_TYPE), $full) ?: '') : '';
    if ($realMime && !preg_match('~^image/(jpeg|png|webp|gif)$~', $realMime) && !in_array($realMime, ['video/mp4', 'video/quicktime', 'video/webm', 'video/x-m4v', 'application/pdf'], true)) { $clean(); $J(['ok' => false, 'error' => strpos($realMime, 'video/') === 0 ? t('صيغة الفيديو غير مدعومة. استخدم MP4 أو MOV أو WebM.') : t('نوع الملف غير مدعوم.')], 415); }
    $z = zernio_or_null($e3); if (!$z) { $clean(); $J(['ok' => false, 'error' => t('خدمة النشر غير متصلة.')], 400); }
    $fn = mb_substr(preg_replace('/[\r\n\/]+/', '', (string)($_POST['filename'] ?? 'video.mp4')), 0, 180) ?: 'video.mp4';
    $mime = $realMime ?: (string)($_POST['mime'] ?? 'video/mp4'); if (!preg_match('~^[\w.+-]+/[\w.+-]+$~', $mime)) $mime = 'video/mp4';
    try { @set_time_limit(600); $url = $z->uploadFile($full, $fn, $mime); $clean(); $J(['ok' => true, 'done' => true, 'publicUrl' => $url]); }
    catch (Throwable $ex) { $clean(); $J(['ok' => false, 'error' => function_exists('pub_err_text') ? pub_err_text($ex->getMessage()) : $ex->getMessage()], 500); }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'bank_list') {
    header('Content-Type: application/json; charset=utf-8');
    $J = function ($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; };
    if (!can('content.plan') && !can('content.bank')) $J(['ok' => false, 'items' => [], 'error' => t('ليست لديك صلاحية مخزون المحتوى. اطلبها من مالك الشركة.')]);
    if (!function_exists('cpl_items')) $J(['ok' => true, 'items' => []]);
    $wid = (int)ws('id'); $pq = db()->prepare('SELECT id, name FROM cp_plans WHERE workspace_id = ? ORDER BY id DESC LIMIT 1000'); $pq->execute([$wid]); $plans = array_map('strval', $pq->fetchAll(PDO::FETCH_KEY_PAIR)); // الأسماء وحدها
    session_write_close(); $off = max(0, (int)($_POST['off'] ?? 0)); $bk = cpl_bank(['q' => (string)($_POST['q'] ?? ''), 'id' => (int)($_POST['id'] ?? 0)], $off, 30); $mimes = $bk['mime']; $out = []; // صفحة بعد صفحة، والبحث على المخزون كله
    foreach ($bk['items'] as $it) {
        $live = array_values(array_filter($it['media_ids'], function ($m) use ($mimes) { return isset($mimes[(int)$m]); })); $alt = cwz_alt($it);
        $cst = []; foreach (['twitter', 'x', 'bluesky', 'mastodon', 'threads', 'instagram'] as $pf) if (($tx = cpl_text_for($it, $pf)) !== trim((string)$it['linkedin'])) $cst[$pf] = $tx; // ما سينشره المخزون على كل منصة
        $media = array_map(function ($m) use ($mimes, $alt) { return ['id' => $m, 'url' => url('media', ['file' => $m]), 'thumb' => url('media', ['file' => $m, 'thumb' => 1]), 'kind' => media_kind((string)($mimes[(int)$m] ?? '')) === 'video' ? 'video' : 'image', 'name' => 'bank-' . $m, 'alt' => $alt, 'bank' => 1]; }, $live);
        $out[] = ['id' => (int)$it['id'], 'title' => (string)(($it['topic'] ?? [])['title'] ?? ''), 'plan' => $plans[(int)$it['plan_id']] ?? '', 'linkedin' => (string)$it['linkedin'], 'x' => (string)$it['x'], 'cst' => (object)$cst, 'gone' => count($it['media_ids']) - count($live), 'media' => $media];
    }
    $J(['ok' => true, 'items' => $out, 'total' => $bk['total'], 'all' => $bk['n'], 'next' => $off + 30 < $bk['total'] ? $off + 30 : 0]);
}
/** حد الذكاء الاصطناعي في هذه الصفحة: 60 طلبًا في الساعة لكل عضو. يُحسب قبل التنفيذ فلا تتجاوزه طلبات متزامنة */
function cp_ai_cap(): string { $k = (int)ws('id') . '|' . (int)(current_user()['id'] ?? 0); if (throttle_count('cpai', $k, 60) >= 60) return t('وصلت إلى حد استخدام الذكاء الاصطناعي هنا في الساعة (%s طلب). حاول بعد قليل.', 60); throttle_hit('cpai', $k); return ''; }
// #7: اكتب عن الصورة (AI بالرؤية، بيصرف كريديت بس لما تدوس)
// تصميم صورة من المنشور: (1) اقتراح وصف إنجليزي احترافي (2) التوليد وحفظه في المكتبة
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['poster_prompt', 'poster_gen'], true)) {
    header('Content-Type: application/json; charset=utf-8');
    $J = function ($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
    if (!can('ai.use')) $J(['ok' => false, 'error' => t('مالكش صلاحية استخدام الذكاء الاصطناعي.')]);
    session_write_close(); // التوليد يطول: لا تنتظر صفحات المستخدم الأخرى
    $styles = ['photo' => 'photorealistic commercial photography, natural light, shallow depth of field', 'minimal' => 'clean minimal flat design, bold modern geometric shapes, strong color blocking that fills the whole canvas',
        '3d' => 'polished 3D render, soft studio lighting, premium materials', 'corporate' => 'corporate B2B visual, professional, trustworthy, blue and neutral palette',
        'illustration' => 'editorial vector illustration, bold shapes, vibrant but balanced colors', 'luxury' => 'luxury aesthetic, dark elegant background, gold accents, dramatic lighting'];
    $vs = (array)(kb_get((int)ws('id'))['visual_style'] ?? []); $bColors = trim((string)($vs['colors'] ?? '')); $bStyle = trim((string)($vs['style'] ?? ''));
    $lgPal = function_exists('kb_logo_palette') ? kb_logo_palette((int)ws('id')) : []; if ($lgPal) $bColors = implode(', ', $lgPal) . ' (from the company logo)' . ($bColors !== '' ? '; secondary: ' . $bColors : '');
    if ($bStyle !== '' || $bColors !== '') $styles['brand'] = $bStyle !== '' ? $bStyle : 'clean professional brand visual';
    $style = isset($styles[$_POST['style'] ?? '']) ? $_POST['style'] : (isset($styles['brand']) ? 'brand' : 'photo');
    $brand = "BRAND IDENTITY (from the company's knowledge base, must be followed): company \"" . ws('name') . "\"." . ($bColors !== '' ? " Brand colors: {$bColors} - use them as the dominant palette." : '') . ($bStyle !== '' ? " Brand visual style: {$bStyle}." : '');
    $aspect = in_array($_POST['aspect'] ?? '', ['1:1', '4:5', '9:16', '16:9'], true) ? $_POST['aspect'] : '1:1';
    if ($_POST['action'] === 'poster_prompt') {
        if (!ai_connection()) $J(['ok' => false, 'error' => t('اربط مزوّد ذكاء اصطناعي أولًا.')]);
        $text = mb_substr(trim((string)($_POST['text'] ?? '')), 0, 3000); if ($text === '' && trim((string)($_POST['idea'] ?? '')) === '') $J(['ok' => false, 'error' => t('اكتب نص المنشور أو فكرتك للصورة أولًا.')]);
        $idea = mb_substr(trim((string)($_POST['idea'] ?? '')), 0, 2000); if (($capE = cp_ai_cap()) !== '') $J(['ok' => false, 'error' => $capE]);
        $head = mb_substr(trim((string)($_POST['headline'] ?? '')), 0, 80); $nref = max(0, min(4, (int)($_POST['nref'] ?? 0))) + (!empty($_POST['use_logo']) ? 1 : 0);
        try {
            $sysP = "You are an award-winning art director and prompt engineer for photorealistic and graphic image models (GPT Image, Gemini Image). Turn the social media post into ONE production-ready English image prompt for a premium, scroll-stopping social visual.\n"
                . "Think first (do not output this): what is the single core message of the post, who is the audience, and what ONE striking visual idea expresses it? Avoid stock-photo cliches (people pointing at screens, handshakes, generic smiling models, random server aisles, floating holograms) unless the post is literally about that; prefer a specific, concrete, story-driven scene or a bold conceptual metaphor.\n"
                . "Write the prompt as one dense paragraph covering, in this order: 1) the visual concept in one line; 2) the hero subject with concrete details (materials, textures, wardrobe, setting); 3) composition for an exact {$aspect} frame: subject large and well framed, clear focal point, depth, rule of thirds; 4) camera and lens (e.g. 35mm or 85mm, aperture) or render style; 5) lighting (direction, quality, color temperature) and mood; 6) color palette; 7) style keywords; 8) quality cues (ultra-detailed, sharp focus, professional color grading, high dynamic range).\n"
                . "MANDATORY framing: full-bleed, edge-to-edge composition that fills the entire canvas; no white or blank areas, no borders, no frames, no margins, no padding, no split layouts, no empty side panels, no collage.\n"
                . "Style: {$styles[$style]}.\n{$brand}\n"
                . ($head !== '' ? "Typography: render the exact headline \"{$head}\" once, large, bold, perfectly spelled, high contrast, integrated into the scene (not on a blank panel), with safe margins from the edges.\n" : "No text, letters, numbers, logos or watermarks anywhere in the image unless a reference logo is attached.\n")
                . ($nref ? "{$nref} reference image(s) are attached (product, logo or person): keep them faithful in shape, colors and proportions and integrate them naturally with matching light and perspective.\n" : '')
                . "End with a short negative list: avoid blank areas, white borders, distorted hands or faces, extra fingers, garbled text, low resolution, oversaturation, clutter.\n"
                . "Return ONLY the final prompt (120-200 words), no quotes, no headings, no preamble.";
            $r = ai_chat([['role' => 'system', 'content' => $sysP],
                ['role' => 'user', 'content' => "POST:\n" . $text . ($idea !== '' ? "\n\nTHE USER'S OWN IDEA FOR THE IMAGE (highest priority - keep their concept, subject and details; translate to English if needed and only enrich it with composition, lighting, camera and quality details):\n" . $idea : '')]], 600, 'compose');
            log_activity('ai.poster_prompt'); $J(['ok' => true, 'prompt' => trim((string)$r['text'], " \n\"")]);
        } catch (Throwable $ex) { $J(['ok' => false, 'error' => cp_ai_err($ex)]); }
    }
    // التوليد
    if (!function_exists('img_provider') || img_provider() === '') $J(['ok' => false, 'error' => t('اربط OpenRouter أو OpenAI أولًا من صفحة التكاملات لتوليد الصور.')]);
    $prompt = mb_substr(trim((string)($_POST['prompt'] ?? '')), 0, 4000); if (mb_strlen($prompt) < 10) $J(['ok' => false, 'error' => t('اكتب وصف الصورة.')]); if (($capE = cp_ai_cap()) !== '') $J(['ok' => false, 'error' => $capE]);
    // الهوية بتتطبق حتى لو المستخدم عدّل الوصف ومسح الألوان
    if ($bColors !== '' && stripos($prompt, $bColors) === false) $prompt .= "\n\nBrand colors (must use as dominant palette): {$bColors}.";
    $prompt .= "\n\nFraming: full-bleed edge-to-edge image filling the entire {$aspect} canvas. No white or empty areas, no borders, margins, frames, side panels or split layout.";
    $wid = (int)ws('id'); $refs = [];
    $okM = ['image/png', 'image/jpeg', 'image/webp']; $lg = !empty($_POST['use_logo']) && function_exists('kb_logo') ? kb_logo($wid) : null; if ($lg && !in_array((string)$lg['mime'], $okM, true)) $lg = null;
    if ($lg) { $refs[] = media_file_path($wid, $lg); $prompt .= "\n\nThe first attached image is the company logo: place it small and clean in a corner, keep its exact shape and colors, do not redraw or distort it."; }
    foreach (array_slice(array_unique(array_map('intval', (array)($_POST['refs'] ?? []))), 0, $lg ? 3 : 4) as $mid) { $mr = media_get($wid, $mid); if ($mr && empty($mr['deleted_at']) && in_array((string)$mr['mime'], $okM, true)) $refs[] = media_file_path($wid, $mr); }
    try {
        $names = img_provider() === 'openai' ? img_openai_generate($prompt, $aspect, 1, $refs, (string)($_POST['quality'] ?? '')) : img_or_generate($prompt, $aspect, $refs);
        $h = @sha1_file(hf_lib_dir($wid) . '/' . $names[0]); $st = db()->prepare('SELECT * FROM media_files WHERE workspace_id = ? AND (sha1 = ? OR name = ?) ORDER BY id DESC LIMIT 1'); $st->execute([$wid, (string)$h, 'ai-' . $names[0]]); $mr = $st->fetch();
        if (!$mr) $J(['ok' => false, 'error' => t('اتولدت الصورة لكن تعذّر حفظها في المكتبة.')]);
        $mr = media_row($mr); log_activity('ai.poster', $aspect . ' ' . $style . ($refs ? ' +' . count($refs) . ' ref' : ''));
        $J(['ok' => true, 'file' => ['id' => $mr['id'], 'url' => $mr['url'], 'thumb' => $mr['thumb'], 'kind' => $mr['kind'], 'name' => $mr['name']]]);
    } catch (Throwable $ex) { $J(['ok' => false, 'error' => cp_ai_err($ex)]); }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'img_caption') {
    header('Content-Type: application/json; charset=utf-8');
    $J = function ($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
    if (!can('ai.use')) $J(['ok' => false, 'error' => t('مالكش صلاحية استخدام الذكاء الاصطناعي.')]);
    if (!ai_connection()) $J(['ok' => false, 'error' => t('اربط مزوّد ذكاء اصطناعي أولًا.')]);
    session_write_close(); $src = (string)($_POST['image'] ?? '');
    if (!preg_match('~^(https?://|data:image/(png|jpe?g|webp);base64,)~i', $src) || strlen($src) > 3000000) $J(['ok' => false, 'error' => t('الصورة غير مناسبة.')]);
    $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 300); if (($capE = cp_ai_cap()) !== '') $J(['ok' => false, 'error' => $capE]);
    try {
        $r = ai_chat([['role' => 'system', 'content' => 'IMG_CAPTION. أنت كاتب محتوى سوشيال ميديا. اكتب منشورًا واحدًا عن هذه الصورة بلغة ملاحظة المستخدم ولهجتها، وبالعربية الفصحى إن لم تكن هناك ملاحظة، في سطرين إلى أربعة، وفي آخره دعوة واحدة إلى إجراء و3 هاشتاجات. لا تخترع أسعارًا ولا معلومات غير ظاهرة.' . (lang() === 'ar' ? '' : ' Write the post in English unless the user note is written in another language.') . ai_country_note()],
            ['role' => 'user', 'content' => [['type' => 'text', 'text' => $note !== '' ? $note : (lang() === 'ar' ? 'اكتب منشور عن الصورة' : 'Write a post about this image, in English')], ['type' => 'image_url', 'image_url' => ['url' => $src]]]]], 500, 'compose');
        log_activity('ai.compose_vision', '1 image');
        $J(['ok' => true, 'text' => trim((string)$r['text'])]);
    } catch (Throwable $ex) { $J(['ok' => false, 'error' => cp_ai_err($ex)]); }
}
// #1 #5: قوالب وهاشتاجات الشركة المحفوظة
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cpt_save') {
    header('Content-Type: application/json; charset=utf-8');
    if (($_POST['kind'] ?? '') === 'sig') { $sv = trim(in_str($_POST, 'data', 600)); $sa = in_str($_POST, 'acc', 64);
        if ($sa !== '') { // توقيع حساب بعينه
            if (!preg_match('/^[\w-]+$/', $sa) || (($al0 = acc_allowed()) !== null && !in_array($sa, $al0, true))) exit(json_encode(['ok' => false, 'error' => t('لا تملك صلاحية هذا الحساب.')], JSON_UNESCAPED_UNICODE));
            $sm = setting_json_edit('cpt_sigs_' . (int)ws('id'), function (array $m) use ($sa, $sv) { unset($m[$sa]); if ($sv !== '') $m[$sa] = $sv; return array_slice($m, -60, null, true); }); log_activity('post.signature', mb_substr($sv, 0, 80)); exit(json_encode(['ok' => true, 'sig' => $sv], JSON_UNESCAPED_UNICODE)); }
        if (!can('posts.manage')) exit(json_encode(['ok' => false, 'error' => t('توقيع الشركة يغيّره من يدير المنشورات. يمكنك حفظ توقيع لحساب محدد.')], JSON_UNESCAPED_UNICODE));
        if ($sv !== (string)setting('cpt_sig_' . (int)ws('id'), '')) { save_setting('cpt_sig_' . (int)ws('id'), $sv); log_activity('post.signature', mb_substr($sv, 0, 80)); } exit(json_encode(['ok' => true, 'sig' => $sv], JSON_UNESCAPED_UNICODE)); }
    $kind = ($_POST['kind'] ?? '') === 'tags' ? 'tags' : 'tpl';
    // زميل غيّر القائمة بعد تحميل الصفحة: لا نكتب فوق تعديله
    $cur = (string)setting('cpt_' . $kind . '_' . (int)ws('id'), '[]');
    if (in_str($_POST, 'base', 40) !== md5($cur)) exit(json_encode(['ok' => false, 'error' => t('غيّر زميل هذه القائمة قبل قليل. حدّث الصفحة ثم أعد تعديلك.')], JSON_UNESCAPED_UNICODE));
    $d = json_decode((string)($_POST['data'] ?? '[]'), true); $clean = [];
    foreach (array_slice((array)$d, -30) as $x) { if (!is_array($x)) continue; $n = mb_substr(trim((string)($x['n'] ?? '')), 0, 40); $v = mb_substr(trim((string)($x[$kind === 'tags' ? 't' : 'b'] ?? '')), 0, $kind === 'tags' ? 600 : 3000); if ($n !== '' && $v !== '') $clean[] = ['n' => $n, $kind === 'tags' ? 't' : 'b' => $v]; }
    if (!can('posts.manage')) { $has = array_map('json_encode', $clean); foreach ((array)json_decode($cur, true) as $x) if (!in_array(json_encode($x), $has, true)) exit(json_encode(['ok' => false, 'error' => t('هذه القائمة مشتركة بين أعضاء الشركة. يمكنك الإضافة إليها، أما التعديل والحذف فلمن يدير المنشورات.')], JSON_UNESCAPED_UNICODE)); }
    log_activity($kind === 'tags' ? 'post.tags_saved' : 'post.tpl_saved', count((array)json_decode($cur, true)) . ' → ' . count($clean));
    $new = json_encode($clean, JSON_UNESCAPED_UNICODE); save_setting('cpt_' . $kind . '_' . (int)ws('id'), $new);
    exit(json_encode(['ok' => true, 'ver' => md5($new)], JSON_UNESCAPED_UNICODE));
}
// #16: أحسن وقت لكل حساب مختار لوحده (من تفاعله هو، مش متوسط كل الحسابات)
if (($_GET['ajax'] ?? '') === 'best' && $z && function_exists('next_best_time')) {
    header('Content-Type: application/json; charset=utf-8');
    $out = []; $few = []; session_write_close();
    $okAcc = acc_allowed(); $want = array_values(array_filter(array_slice(array_filter(array_map('strval', (array)($_GET['acc'] ?? []))), 0, 8), function ($a) use ($okAcc) { return $okAcc === null || in_array($a, $okAcc, true); }));
    if (count($want) > 1) { $bp = zernio_profile(); an_prefetch($z, array_map(function ($a) use ($bp) { return ['/v1/analytics/best-time', ['profileId' => $bp, 'accountId' => $a]]; }, $want)); } // كلها معًا، لا واحدًا بعد الآخر
    foreach ($want as $acc) {
        $nn = null; $nb = next_best_time($z, $acc, $nn);
        if ($nb) $out[] = ['acc' => $acc, 'at' => $nb->format('Y-m-d\TH:i'), 'label' => weekday_name((int)$nb->format('w')) . ' ' . cp_hm($nb)]; elseif ($nn !== null) $few[] = $acc;
    }
    exit(json_encode(['ok' => true, 'items' => $out, 'few' => $few], JSON_UNESCAPED_UNICODE));
}
// أقرب موعد فارغ في الطابور، وهل له مواعيد مفعّلة أصلًا
if (($_GET['ajax'] ?? '') === 'queue' && $z) {
    header('Content-Type: application/json; charset=utf-8'); session_write_close();
    try {
        $prof = current_profile_id($z); $qAll = $prof ? pub_queues($z, (string)$prof) : []; $rq = pub_queue_ready($qAll); $ch = pub_queue_choices($qAll);
        if (!$rq) exit(json_encode(['ok' => true, 'has' => false]));
        if (isset($_GET['list'])) exit(json_encode(['ok' => true, 'has' => true, 'qs' => $ch], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)); // الأسماء وحدها، دون قراءة المواعيد
        foreach ($qAll as $q1) if ((string)($q1['_id'] ?? '') === in_str($_GET, 'q', 70) && pub_queue_ready([$q1])) $rq = $q1; // الذي اختاره المستخدم
        $sl = array_map(function ($s) { return (int)strtotime(is_array($s) ? (string)($s['scheduledFor'] ?? $s['time'] ?? '') : (string)$s); }, (array)pub_queue_preview($z, (string)$prof, (string)($rq['_id'] ?? '') ?: null, 30));
        $busy = []; $cut = false; if ($sl) foreach (prq_all($z, (string)$prof, false, $cut, max($sl))[0] as $l) foreach ($l as $x) $busy[(int)strtotime((string)$x['scheduledFor'])] = 1; // كل المجدول حتى آخر موعد معروض
        $nx = ''; foreach ($sl as $ts) { if ($ts < time() + 60 || isset($busy[$ts])) continue; $nx = (new DateTime('@' . $ts))->setTimezone(new DateTimeZone(site_timezone()))->format('Y-m-d\TH:i'); break; }
        exit(json_encode(['ok' => true, 'has' => true, 'next' => $nx, 'q' => (string)($rq['_id'] ?? ''), 'qs' => $ch], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    } catch (Throwable $e) { error_log('compose queue next: ' . $e->getMessage()); exit(json_encode(['ok' => false])); }
}
// حالة المنشور على كل منصة بعد «الآن» (أرقام المنشورات من الجلسة فقط)
if (($_GET['ajax'] ?? '') === 'state' && $z) {
    header('Content-Type: application/json; charset=utf-8'); $ids = (array)($_SESSION['cp_state'] ?? []); session_write_close();
    $rows = []; Zernio::$noCache = true;
    try { foreach (array_slice($ids, 0, 5) as $i1) foreach (pub_result_rows(['post' => pub_get_post($z, (string)$i1)]) as $r1) { if ($r1['e'] !== '') $r1['e'] = pub_err_text($r1['e']); $rows[] = $r1; } } catch (Throwable $e) { exit(json_encode(['ok' => false])); }
    exit(json_encode(['ok' => true, 'rows' => $rows], JSON_UNESCAPED_UNICODE));
}
// تقدّم إنشاء المواعيد الإضافية في الخلفية
if (($_GET['ajax'] ?? '') === 'xrun') {
    header('Content-Type: application/json; charset=utf-8'); session_write_close(); $xr = cp_xrun_get();
    echo json_encode(['ok' => true, 'run' => $xr ? array_diff_key($xr, ['pl' => 1, 'todo' => 1]) : null, 'now' => time()], JSON_UNESCAPED_UNICODE);
    if ($z && cp_xrun_stalled()) { response_finish(); cp_xrun_go($z); } exit; // توقفت العملية: نكمل من حيث وقفت
}
// #11: لينك متتبع للمنشور
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['coupon_new', 'track_link', 'cta_word'], true) && !(module_enabled('crm') && can('crm.view'))) { header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => false, 'error' => t('مالكش صلاحية.')], JSON_UNESCAPED_UNICODE)); }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'coupon_new') {
    header('Content-Type: application/json; charset=utf-8');
    $cp = coupon_make((string)($_POST['code'] ?? ''), (string)($_POST['label'] ?? ''));
    exit(json_encode($cp ? ['ok' => true, 'code' => $cp] : ['ok' => false, 'error' => t('الكود ده مستخدم قبل كده. اختار كود تاني.')], JSON_UNESCAPED_UNICODE));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'track_link') {
    header('Content-Type: application/json; charset=utf-8');
    $u = trim((string)($_POST['url'] ?? ''));
    if (!preg_match('~^https?://~i', $u)) exit(json_encode(['ok' => false, 'error' => t('اكتب رابط يبدأ بـ https://')], JSON_UNESCAPED_UNICODE));
    $lk = crm_link_make($u, mb_substr(trim((string)($_POST['label'] ?? '')), 0, 160));
    exit(json_encode(['ok' => true, 'short' => crm_link_short($lk['code'])], JSON_UNESCAPED_UNICODE));
}
// كلمة الدعوة (اللي العميل يكتبها في الكومنت): بتتغير من هنا، والكلمة الجديدة بتبقى الأولى ومعاها الكلمات القديمة عشان التعليقات القديمة تفضل تتلقط
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cta_word') {
    header('Content-Type: application/json; charset=utf-8');
    if (!is_ws_owner() && !can('crm.manage')) { echo json_encode(['ok' => false, 'error' => t('مالكش صلاحية.')], JSON_UNESCAPED_UNICODE); exit; } // إعداد على مستوى الشركة
    $w = trim(preg_replace('/[,«»"\'\s]+/u', ' ', (string)($_POST['word'] ?? '')));
    if ($w === '' || mb_strlen($w) > 30) { echo json_encode(['ok' => false, 'error' => t('اكتب كلمة قصيرة (لحد 30 حرف).')], JSON_UNESCAPED_UNICODE); exit; }
    $all = array_values(array_unique(array_merge([mb_strtolower($w)], crm_cta_words())));
    save_setting('crm_cta_words_' . (int)ws('id'), implode(', ', array_slice($all, 0, 12)));
    echo json_encode(['ok' => true, 'word' => $w], JSON_UNESCAPED_UNICODE); exit;
}
// #36 + #37: رد أوتوماتيك على كلمة الدعوة (رد عام + رسالة خاصة فيها اللينك) لكل الحسابات المختارة، مرة واحدة لكل حساب
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cta_auto') {
    header('Content-Type: application/json; charset=utf-8');
    $J = function ($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
    if (!$z) $J(['ok' => false, 'error' => $err ?: t('اربط Zernio أولًا.')]);
    if (!module_enabled('automations')) $J(['ok' => false, 'error' => t('القسم ده مقفول للشركة دي. صاحب الشركة يقدر يفتحه من الإعدادات.')]);
    if (!can('automations.manage')) $J(['ok' => false, 'error' => t('مالكش صلاحية.')]);
    $word = mb_substr(trim((string)($_POST['word'] ?? '')), 0, 40);
    $dm = mb_substr(trim((string)($_POST['dm'] ?? '')), 0, 900);
    $reply = mb_substr(trim((string)($_POST['reply'] ?? '')), 0, 300);
    $ids = array_slice(array_map('strval', (array)($_POST['accounts'] ?? [])), 0, 30);
    if ($word === '' || !$ids) $J(['ok' => false, 'error' => t('اختر الحسابات أولًا.')]);
    try {
        $accs = []; foreach (ip_accounts($z, ip_automation_platforms()) as $a) $accs[$a['_id']] = $a;
        $existing = [];
        foreach (ip_automations($z) as $au) foreach ((array)($au['keywords'] ?? []) as $k) $existing[($au['accountId'] ?? '') . '|' . mb_strtolower((string)$k)] = 1;
        $made = 0; $skip = []; $had = 0; $okA = acc_allowed();
        foreach ($ids as $id) {
            if (!isset($accs[$id]) || ($okA !== null && !in_array($id, $okA, true))) { $skip[] = $id; continue; } // حساب غير مسموح لهذا العضو
            if (isset($existing[$id . '|' . mb_strtolower($word)])) { $had++; continue; }
            $a = $accs[$id]; $canDm = ip_automation_dm_platform((string)$a['platform']);
            if (!$canDm && $reply === '') { $skip[] = $id; continue; }
            $pid = is_string($a['profileId'] ?? null) ? $a['profileId'] : (string)($a['profileId']['_id'] ?? '');
            $body = ['profileId' => $pid !== '' ? $pid : current_profile_id($z), 'accountId' => $id, 'trigger' => 'comment', 'name' => mb_substr(t('دعوة: %s', $word), 0, 100),
                'keywords' => [$word], 'matchMode' => 'word', 'isActive' => true];
            if ($canDm) $body['dmMessage'] = $dm !== '' ? $dm : $reply;
            if ($reply !== '') $body['commentReply'] = $reply;
            ip_create_automation($z, $body); $made++;
        }
        log_activity('automation.cta', $word . ' ' . $made);
        $J(['ok' => true, 'made' => $made, 'had' => $had, 'skip' => count($skip)]);
    } catch (ZernioException $ex) { if (!empty($made)) log_activity('automation.cta', $word . ' ' . $made); $J(['ok' => false, 'error' => $ex->getMessage()]); }
    catch (Throwable $ex) { error_log('compose cta_auto: ' . $ex->getMessage()); $J(['ok' => false, 'error' => t('حدثت مشكلة. حاول مرة أخرى.')]); }
}
$accounts = [];
$boards = [];
$apiError = null;
$profileId = null;
$validation = null; $cpNoQueue = false;
$old = ['content' => '', 'accounts' => [], 'when' => '', 'mode' => 'queue', 'opt' => [], 'rec' => [], 'extra' => [], 'ab' => ['', 24]];
$done = $_SESSION['cp_done'] ?? null;
unset($_SESSION['cp_done']);
if ($done) $_SESSION['cp_dup'] = ['text' => (string)($done['text'] ?? ''), 'acc' => (array)($done['acc'] ?? []), 'media' => (array)($done['media'] ?? []), 'opt' => (array)($done['opt'] ?? [])];
// تكرار منشور من صفحة المنشورات: النص والحسابات بس، والمستخدم يراجع قبل النشر
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET['dup_last']) && !empty($_SESSION['cp_dup'])) { // «كرّره»: النص من الجلسة لا من الرابط، فيعمل في أي تبويب
    $old['content'] = mb_substr((string)($_SESSION['cp_dup']['text'] ?? ''), 0, 10000);
    $old['accounts'] = array_values(array_filter(array_map('strval', (array)($_SESSION['cp_dup']['acc'] ?? [])), function ($x) { return preg_match('/^[\w-]{1,64}$/', $x); }));
    $old['opt'] = (array)($_SESSION['cp_dup']['opt'] ?? []); foreach ($old['opt'] as &$o0) if (is_array($o0)) unset($o0['consent']); unset($o0); // إقرار تيك توك يُسأل عنه كل مرة
}
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['dup_text'])) {
    $old['content'] = mb_substr((string)$_GET['dup_text'], 0, 10000);
    $old['accounts'] = array_values(array_filter(array_map('trim', explode(',', (string)($_GET['dup_acc'] ?? ''))), function ($x) { return preg_match('/^[\w-]{1,64}$/', $x); }));
}
if ($_SERVER['REQUEST_METHOD'] === 'GET' && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', (string)($_GET['when'] ?? ''))) { $old['when'] = (string)$_GET['when']; $old['mode'] = 'schedule'; } // رابط بموعد (من التقويم) يفتح على «جدولة»
// تعديل منشور مجدول أو مسودة بنفس واجهة الإنشاء
$cpRet = ps_ret($_POST['ret'] ?? $_GET['ret'] ?? ''); $editId = preg_match('/^[\w-]{1,64}$/', (string)($_POST['edit_id'] ?? $_GET['edit'] ?? '')) ? (string)($_POST['edit_id'] ?? $_GET['edit']) : '';
$editMedia = $_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET['dup_last']) ? (array)($_SESSION['cp_dup']['media'] ?? []) : []; $editPost = null; $editQueued = false; // «كرّره» يعيد الوسائط أيضًا
if ($editId !== '' && !can('posts.manage')) { flash('error', t('مالكش صلاحية تفتح الصفحة دي. اطلبها من صاحب الشركة.')); redirect(url('posts')); }

if ($editId !== '' && isset(mcp_pending_drafts((int)ws('id'))[$editId])) { flash('error', t('هذه المسودة تنتظر موافقة المدير. وافق عليها أو ارفضها من صفحة «الموافقات».')); redirect(url('approvals')); }
if ($z && $editId !== '') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') Zernio::$noCache = true; // المقارنة بنسخة الزميل تحتاج المحفوظ الآن
    $cpDown = false; try { $editPost = pub_get_post($z, $editId); } catch (Throwable $e) { $editPost = null; $cpDown = !($e instanceof ZernioException) || (int)$e->status !== 404; if ($cpDown) error_log('compose edit read: ' . $e->getMessage()); }
    if ($cpDown && $_SERVER['REQUEST_METHOD'] !== 'POST') { flash('error', t('تعذّر فتح المنشور الآن بسبب عطل مؤقت في خدمة النشر. لم يتغير شيء؛ أعد المحاولة بعد دقيقة.')); redirect(url('posts')); }
    $cpFailed = $editPost && ($editPost['status'] ?? '') === 'failed' && !array_filter((array)($editPost['platforms'] ?? []), function ($x) { return in_array((string)($x['status'] ?? ''), ['published', 'publishing'], true) || !empty($x['platformPostId']); }); // فشل على كل المنصات ولم يظهر على أي منها: يُعدَّل كاملًا
    if (!$cpDown && !$cpFailed && (!$editPost || !in_array((string)($editPost['status'] ?? ''), ['scheduled', 'draft'], true))) { flash('error', t('يمكن تعديل المنشورات المجدولة والمسودات فقط من هنا.')); redirect(url('post_edit', ['id' => $editId, 'classic' => 1] + ($cpRet !== '' ? ['ret' => $cpRet] : []))); }
    $editQueued = ($editPost['status'] ?? '') === 'scheduled' && (!empty($editPost['queuedFromProfile']) || !empty($editPost['queueId']) || !empty($editPost['queueSlot']));
    if ($editPost) $editMedia = function_exists('ps_media') ? ps_media($editPost) : (array)($editPost['mediaItems'] ?? []);
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $old['content'] = (string)($editPost['content'] ?? ''); $old['mode'] = ($editPost['status'] ?? '') === 'draft' ? 'draft' : 'schedule';
        if (!empty($editPost['scheduledFor'])) { try { $wd = new DateTime((string)$editPost['scheduledFor']); if (!$cpFailed || $wd > new DateTime('now')) $old['when'] = $wd->setTimezone(new DateTimeZone(site_timezone()))->format('Y-m-d\TH:i'); } catch (Throwable $e) {} }
        $rc0 = (array)($editPost['recycling'] ?? []); if (!empty($rc0['enabled'])) $old['rec'] = ['on' => 1, 'gap' => (string)max(1, (int)($rc0['gap'] ?? 1)), 'freq' => ($rc0['gapFreq'] ?? '') === 'week' ? 'week' : 'month', 'count' => (int)($rc0['expireCount'] ?? 0) ?: '']; // إعادة النشر المحفوظة تظهر عند التعديل
        foreach ((array)($editPost['platforms'] ?? []) as $pl) { $aid = pub_acc_id($pl['accountId'] ?? ''); if ($aid === '') continue; $old['accounts'][] = $aid; $d = (array)($pl['platformSpecificData'] ?? []);
            $o = ['custom' => (string)($pl['customContent'] ?? ''), 'first_comment' => (string)($d['firstComment'] ?? ''), 'title' => (string)($d['title'] ?? ''), 'board' => (string)($d['boardId'] ?? ''), 'link' => (string)($d['link'] ?? ''), 'visibility' => (string)($d['visibility'] ?? ''), 'privacy' => (string)($d['privacyLevel'] ?? '')];
            if (!empty($d['madeForKids'])) $o['kids'] = 1; if (!empty($d['disableLinkPreview'])) $o['no_preview'] = 1;
            if (($pl['platform'] ?? '') === 'tiktok') foreach (['comment' => 'allowComment', 'duet' => 'allowDuet', 'stitch' => 'allowStitch', 'consent' => 'expressConsentGiven'] as $ok0 => $dk0) if (array_key_exists($dk0, $d) ? $d[$dk0] : $ok0 !== 'consent') $o[$ok0] = 1; // المحفوظ في المنشور، لا الافتراضي
            if (($d['contentType'] ?? '') !== '') $o['type'] = (string)$d['contentType']; elseif (isset($d['shareToFeed']) && !$d['shareToFeed']) $o['type'] = 'reel_only';
            $old['opt'][$aid] = array_filter($o, function ($v) { return $v !== ''; }); }
    }
}
if ($z) {
    try {
        $profileId = current_profile_id($z);
        $accAll = acc_filter(array_values(array_filter($z->accounts(zernio_profile()), function ($a) { return ps_can_post((string)($a['platform'] ?? '')); }))); // واتساب وإعلانات ميتا ليست وجهات نشر
        $accUp = function ($a) { return ($a['isActive'] ?? true) && empty($a['needsReconnection']); };
        $accounts = array_values(array_filter($accAll, $accUp)); $accDown = array_values(array_filter($accAll, function ($a) use ($accUp) { return !$accUp($a); }));
        foreach ($accounts as $a) {
            if ($a['platform'] === 'pinterest') {
                $bk = 'cp_boards_' . (int)ws('id'); $bc = $_SESSION[$bk][$a['_id']] ?? null; // تُجلب مرة كل 10 دقائق لا عند كل تحميل
                if (is_array($bc) && ($bc['at'] ?? 0) > time() - 600) { $boards[$a['_id']] = (array)$bc['b']; continue; }
                try {
                    $boards[$a['_id']] = pub_pinterest_boards($z, $a['_id']); $_SESSION[$bk][$a['_id']] = ['at' => time(), 'b' => $boards[$a['_id']]];
                } catch (ZernioException $ex) {
                    $boards[$a['_id']] = [];
                }
            }
        }
    } catch (ZernioException $ex) {
        $apiError = $ex->getMessage();
    }
}

/** ما ضُبط على المنشور من مكان آخر (متعاونون، وسوم أشخاص، زر جوجل…) يبقى عند التعديل. تُستبدل خانات النموذج وحدها */
function cpro_keep_item(array $item, array $orig): array
{
    $own = ['tiktok' => ['privacyLevel', 'allowComment', 'allowDuet', 'allowStitch', 'contentPreviewConfirmed', 'expressConsentGiven'], 'youtube' => ['title', 'visibility', 'madeForKids', 'firstComment'],
        'pinterest' => ['boardId', 'title', 'link'], 'instagram' => ['contentType', 'shareToFeed', 'firstComment'], 'facebook' => ['contentType', 'firstComment'], 'linkedin' => ['firstComment', 'disableLinkPreview']][$item['platform']] ?? [];
    $o = (array)($orig['platformSpecificData'] ?? []); $ct = (string)($o['contentType'] ?? '');
    if ($ct !== '' && !in_array($ct, ['story', 'reel'], true)) $own = array_diff($own, ['contentType']); // نوع لا يعرضه النموذج
    $d = (array)($item['platformSpecificData'] ?? []) + array_diff_key($o, array_flip($own));
    if ($d) $item['platformSpecificData'] = $d;
    return $item;
}

/** سلسلة X محفوظة في المنشور وتغيّر نصه: بلا هذا يُنشر النص القديم. كانت تقسيم النص نفسه: تُقسَّم من جديد أو تُلغى. كانت سلسلة مستقلة: تتغير أول تغريدة */
function cpro_thread(array $item, string $new, string $was): array
{
    $th = (array)($item['platformSpecificData']['threadItems'] ?? []); if (!$th || !in_array($item['platform'] ?? '', ['twitter', 'x'], true)) return $item;
    $n = function ($s) { return trim((string)preg_replace('/\s+/u', ' ', (string)$s)); }; if ($n($new) === $n($was)) return $item;
    if ($n($th[0]['content'] ?? '') === $n($was) && count($th) > 1) { $item['platformSpecificData']['threadItems'][0]['content'] = trim($new); return $item; }
    $ps = function_exists('cck_thread') ? cck_thread(trim($new)) : []; unset($item['platformSpecificData']['threadItems']);
    if ($ps) $item['platformSpecificData']['threadItems'] = array_map(function ($s) { return ['content' => $s]; }, $ps);
    if (!$item['platformSpecificData']) unset($item['platformSpecificData']);
    return $item;
}

$allowedMime = [
    'image/jpeg' => 'image', 'image/png' => 'image', 'image/webp' => 'image', 'image/gif' => 'gif',
    'video/mp4' => 'video', 'video/quicktime' => 'video', 'video/webm' => 'video',
    'application/pdf' => 'document',
];

// النشر ضغط وZernio مش متاح: مابننشرش، بس بنرجّع كل اللي كتبه واختاره عشان مايضيعش
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $apiError && (string)($_POST['content'] ?? '') !== '') {
    $old['content'] = trim((string)$_POST['content']); $old['accounts'] = array_map('strval', (array)($_POST['accounts'] ?? []));
    $old['when'] = (string)($_POST['when'] ?? ''); $old['mode'] = in_array($_POST['mode'] ?? '', ['now', 'schedule', 'draft', 'queue'], true) ? $_POST['mode'] : 'queue';
    $old['opt'] = (array)($_POST['opt'] ?? []); $old['rec'] = (array)($_POST['rec'] ?? []);
    $old['ab'] = [is_string($_POST['ab_text'] ?? null) ? mb_substr($_POST['ab_text'], 0, 10000) : '', max(1, min(168, (int)($_POST['ab_gap'] ?? 24)))];
    $old['extra'] = array_slice(array_values(array_filter(array_map('strval', (array)($_POST['extra_when'] ?? [])), function ($x) { return preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $x); })), 0, 60);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $z && !$apiError) {
    $old['content'] = trim((string)($_POST['content'] ?? ''));
    $old['accounts'] = array_map('strval', (array)($_POST['accounts'] ?? []));
    $old['when'] = (string)($_POST['when'] ?? '');
    $old['mode'] = in_array($_POST['mode'] ?? '', ['now', 'schedule', 'draft', 'queue'], true) ? $_POST['mode'] : 'schedule';
    $old['opt'] = (array)($_POST['opt'] ?? []); $old['qid'] = preg_match('/^[\w-]{1,64}$/', in_str($_POST, 'queue_id', 70)) ? in_str($_POST, 'queue_id', 70) : '';
    $old['rec'] = (array)($_POST['rec'] ?? []);
    $old['ab'] = [is_string($_POST['ab_text'] ?? null) ? mb_substr($_POST['ab_text'], 0, 10000) : '', max(1, min(168, (int)($_POST['ab_gap'] ?? 24)))];
    $old['extra'] = array_slice(array_values(array_filter(array_map('strval', (array)($_POST['extra_when'] ?? [])), function ($x) { return preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $x); })), 0, 60);
    $onlyCheck = ($_POST['action'] ?? '') === 'validate';
    // الموعد كان صالحًا لحظة الضغط ومضى أثناء رفع الملفات: يُنشر بعد دقيقة بدل رفض المنشور
    $sentAt = (string)($_POST['sent_at'] ?? '');
    if (!$onlyCheck && $old['mode'] === 'schedule' && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $sentAt) && $old['when'] >= $sentAt) {
        $tzG = new DateTimeZone(site_timezone()); $nG = new DateTime('now', $tzG); $wG = DateTime::createFromFormat('Y-m-d\TH:i', $old['when'], $tzG);
        if ($wG && $wG <= $nG && $wG > (clone $nG)->modify('-30 minutes')) { $old['when'] = (clone $nG)->modify('+2 minutes')->format('Y-m-d\TH:i'); $cpLate = true; }
    }

    $byId = [];
    foreach ($accounts as $a) $byId[$a['_id']] = $a;
    $platforms = [];
    $orig = []; foreach ((array)($editPost['platforms'] ?? []) as $pl) $orig[pub_acc_id($pl['accountId'] ?? '')] = (array)$pl;
    foreach ($old['accounts'] as $id) {
        if (!isset($byId[$id])) continue;
        $it0 = cpro_keep_item(cpro_platform_item($byId[$id], (array)($old['opt'][$id] ?? [])), $orig[$id] ?? []); $or0 = $orig[$id] ?? [];
        $platforms[] = $or0 ? cpro_thread($it0, (string)($it0['customContent'] ?? $old['content']), (string)(trim((string)($or0['customContent'] ?? '')) !== '' ? $or0['customContent'] : ($editPost['content'] ?? ''))) : $it0;
    }

    $errors = !empty($cpDown) ? [t('تعذّرت قراءة المنشور من خدمة النشر، فلم نحفظ تعديلك. ما كتبته باقٍ هنا؛ أعد الحفظ بعد دقيقة.')] : [];
    if (!$platforms && $old['mode'] !== 'draft') $errors[] = t('اختار حساب واحد على الأقل.');
    if (!$onlyCheck && $old['mode'] !== 'draft') foreach ($platforms as $pl1) if ($pl1['platform'] === 'tiktok' && empty($old['opt'][$pl1['accountId']]['consent'])) $errors[] = t('لا يُنشر على تيك توك دون الإقرار بمراجعة الفيديو وموافقته سياسات تيك توك.');
    if ($old['mode'] !== 'draft') foreach ($platforms as $pl1) if ($pl1['platform'] === 'tiktok' && empty($pl1['platformSpecificData']['privacyLevel'])) { $errors[] = t('اختر من يشاهد المنشور على تيك توك قبل النشر.'); break; }
    foreach ($platforms as &$pl0) {
        if ($pl0['platform'] === 'youtube' && trim((string)($pl0['platformSpecificData']['title'] ?? '')) === '' && ($ln = trim((string)strtok((string)$old['content'], "\n"))) !== '') $pl0['platformSpecificData']['title'] = mb_substr($ln, 0, 100);
        if ($pl0['platform'] === 'pinterest' && empty($pl0['platformSpecificData']['boardId']) && !empty($boards[$pl0['accountId']][0]['id'])) $pl0['platformSpecificData']['boardId'] = (string)$boards[$pl0['accountId']][0]['id']; // «أول لوحة (تلقائي)»
        if ($pl0['platform'] === 'pinterest' && $old['mode'] !== 'draft' && empty($pl0['platformSpecificData']['boardId'])) $errors[] = t('اختر لوحة بنترست التي يُنشر عليها المنشور.');
    } unset($pl0);
    $cpTimeErr = function () use (&$old) { if ($old['mode'] !== 'schedule') return null; $pre = cp_when((string)$old['when']); if (!$pre) return preg_match('/^\d{4}-\d{2}-\d{2}T/', (string)$old['when']) ? t('تاريخ النشر غير موجود في التقويم. اختر تاريخًا صحيحًا.') : t('اختار تاريخ ووقت النشر.'); if ($pre > new DateTime('+5 years')) return t('الموعد بعيد جدًّا. اختر موعدًا خلال خمس سنوات.'); return $pre < new DateTime('now', new DateTimeZone(site_timezone())) ? t('وقت النشر لازم يكون في المستقبل.') : null; };

    // فحص المحتوى عند Zernio قبل أي حاجة
    // وسائط ستُرفع الآن: يكفي فحص واحد كامل بعد رفعها
    $vMore = !empty($_FILES['media']['name'][0]) || !empty($_POST['ai_media']) || !empty($_POST['lib_media']); $vLate = $vMore && !$onlyCheck && $old['mode'] !== 'draft';
    if ($platforms && !$vLate) {
        try {
            // الفحص يسبق رفع الملفات: نرسل معه الوسائط الجاهزة (فيديو رُفع مباشرة)، وإن كانت الوسائط ستُرفع بعده فلا نعدّ «لا توجد وسائط» خطأً
            $vKeep = []; foreach (array_slice((array)($_POST['keep_media'] ?? []), 0, 10) as $km0) { $km0 = json_decode((string)$km0, true); if (is_array($km0) && preg_match('~^https://~i', (string)($km0['url'] ?? ''))) $vKeep[(string)$km0['url']] = ['type' => in_array((string)($km0['type'] ?? ''), ['image', 'video', 'document'], true) ? $km0['type'] : 'image', 'url' => (string)$km0['url']]; }
            $validation = pub_validate_post($z, ['content' => $old['content'], 'platforms' => $platforms] + ($vKeep ? ['mediaItems' => array_values($vKeep)] : []));
            if (($vKeep || $vMore) && !empty($validation['errors'])) { $validation['errors'] = array_values(array_filter((array)$validation['errors'], function ($v) { return !preg_match('/requires? media|media (content )?(is )?required/i', (string)($v['error'] ?? '')); })); if (!$validation['errors']) $validation['valid'] = true; }
            if (empty($validation['valid']) && $old['mode'] !== 'draft') $errors[] = t('خدمة النشر لقت مشاكل في المنشور، راجعها تحت.'); // المسودة تُحفظ ولو ناقصة، والملاحظات تظهر تحتها
        } catch (ZernioException $ex) {
            $errors[] = pub_err_text($ex->getMessage());
        } catch (Throwable $ex) {
            // أي خطأ غير متوقع (شبكة/تحويل) مايوقعش الصفحة؛ نكمّل من غير فحص مسبق
            error_log('compose pub_validate_post: ' . $ex->getMessage());
            $errors[] = t('تعذّر فحص المنشور الآن. حاول مرة أخرى بعد دقيقة.');
        }
    }

    $cpAbCheck = function (array $pls, array $media) use ($z, &$errors) {
        foreach ($pls as &$pl) unset($pl['customContent']); unset($pl);
        try { $v = pub_validate_post($z, ['content' => mb_substr(trim((string)$_POST['ab_text']), 0, 10000), 'platforms' => $pls] + ($media ? ['mediaItems' => $media] : []));
            if (is_array($v) && empty($v['valid'])) foreach ((array)($v['errors'] ?? []) as $x) { if (!$media && preg_match('/requires? media|media (content )?(is )?required/i', (string)($x['error'] ?? ''))) continue; $errors[] = t('النسخة (ب)، %1$s: %2$s', platform_label((string)($x['platform'] ?? '')), pub_err_text((string)($x['error'] ?? ''))); }
        } catch (Throwable $ex) { error_log('compose ab validate: ' . $ex->getMessage()); }
    };
    if ($onlyCheck) {
        if (($te = $cpTimeErr()) !== null) $errors[] = $te;
        if ($old['mode'] === 'queue') { $qs0 = null; try { $qa0 = $profileId ? pub_queues($z, (string)$profileId) : []; $qs0 = ($rq0 = pub_queue_ready($qa0)) ? [$rq0] : []; if ($rq0 && $old['qid'] !== '' && !in_array($old['qid'], array_column(pub_queue_choices($qa0), 'id'), true)) $errors[] = t('الطابور الذي اخترته متوقف أو حُذف. اختر طابورًا آخر.'); } catch (Throwable $e) { $qs0 = null; } if ($qs0 !== null && !$qs0) { $cpNoQueue = true; $errors[] = can('posts.manage') ? t('لا يوجد طابور مفعّل له مواعيد. فعّل الطابور أو أضف مواعيده، أو اختر «جدولة».') : t('لا توجد مواعيد للطابور بعد. اطلب من مدير المنشورات تحديدها، أو اختر «جدولة» لوقت محدد.'); } }
        if ($old['content'] === '' && empty($vKeep) && empty($vMore)) $errors[] = t('اكتب نص المنشور أو ارفع صورة/فيديو.');
        // الفحص يطبّق القواعد نفسها التي يطبّقها التنفيذ: أنواع المرفقات تُقدَّر دون رفعها
        $cTypes = array_map(function ($k) { return (string)$k['type']; }, array_values($vKeep ?? [])); $cKv = in_array('video', $cTypes, true);
        if (!empty($_FILES['media']['tmp_name'])) { $fi0 = new finfo(FILEINFO_MIME_TYPE); foreach ((array)$_FILES['media']['tmp_name'] as $i0 => $tmp0) { if (($_FILES['media']['error'][$i0] ?? 4) !== UPLOAD_ERR_OK || !is_uploaded_file($tmp0)) continue; $k0 = $allowedMime[(string)$fi0->file($tmp0)] ?? null; if ($k0 === null) { $errors[] = t('نوع الملف "%s" غير مدعوم.', $_FILES['media']['name'][$i0]); continue; } if ($k0 === 'video' && $cKv) continue; $cTypes[] = $k0; } }
        foreach (array_slice(array_unique((array)($_POST['ai_media'] ?? [])), 0, 4) as $n0) $cTypes[] = substr((string)$n0, -4) === '.mp4' ? 'video' : 'image';
        foreach (array_slice(array_unique(array_map('intval', (array)($_POST['lib_media'] ?? []))), 0, 10) as $mid0) { $mr0 = $mid0 ? media_get((int)ws('id'), $mid0) : null; if (!$mr0 || !empty($mr0['deleted_at'])) continue; $k0 = media_kind((string)$mr0['mime']); if (in_array($k0, ['image', 'video'], true)) $cTypes[] = $k0; elseif ($mr0['mime'] === 'application/pdf') $cTypes[] = 'document'; }
        if ($old['mode'] !== 'draft') foreach (mcp_post_media_errors($cTypes, array_values(array_unique(array_map(function ($x) { return (string)($x['platform'] ?? ''); }, $platforms)))) as $e0) $errors[] = $e0;
        $abT = trim((string)($_POST['ab_text'] ?? ''));
        if ($abT !== '' && $platforms && in_array($old['mode'], ['schedule', 'now'], true)) $cpAbCheck($platforms, array_values($vKeep ?? []));
        if ($abT !== '' && !in_array($old['mode'], ['schedule', 'now'], true)) $errors[] = t('اختبار A/B يعمل مع الجدولة أو النشر الآن فقط. غيّر طريقة النشر أو احذف النسخة (ب).');
        if ($abT !== '' && setting('post_approval_' . (int)ws('id'), '0') === '1' && !can('posts.manage') && $old['mode'] !== 'draft') $errors[] = t('اختبار A/B غير متاح للمنشورات التي تحتاج موافقة المدير. احذف النسخة (ب) أو اطلب من المدير النشر.');
        if ($editId !== '' && ($abT !== '' || ($old['mode'] === 'schedule' && $old['extra']))) $errors[] = t('التكرار ونسخة A/B غير متاحين عند تعديل منشور موجود. احذفهما أو أنشئ منشورًا جديدًا.');
        if ($old['mode'] === 'schedule') { foreach ($old['extra'] as $x0) if (($e0 = cp_extra_err($x0)) !== null) $errors[] = $e0; }
        foreach ($platforms as $pl1) if (($pl1['platform'] ?? '') === 'tiktok' && $old['mode'] !== 'draft' && empty($old['opt'][$pl1['accountId']]['consent'])) $errors[] = t('لا يُنشر على تيك توك دون الإقرار بمراجعة الفيديو وموافقته سياسات تيك توك.');
        if (!$errors) flash('success', t('المنشور سليم وجاهز.'));
        foreach (array_values(array_unique($errors)) as $m) flash('error', $m);
    } else {
        // الفحص الرخيص قبل رفع الملفات: ميعاد فات أو فاضي (يمنع رفع الملفات لو الميعاد غلط).
        // التحقّق النهائي وبناء scheduledFor بيحصل في فرع الجدولة تحت؛ هنا بس short-circuit من غير ما نضيف الخطأ مرتين.
        if (!$errors && ($te = $cpTimeErr()) !== null) $errors[] = $te;
        if (!$errors && $old['mode'] === 'schedule') foreach ($old['extra'] as $x0) if (($e0 = cp_extra_err($x0)) !== null) $errors[] = $e0; // قبل رفع الملفات
        // عدّل زميل المنشور بعد فتحه: لا يُستبدل عمله دون اختيار صريح
        $cpVer = is_string($_POST['ver'] ?? null) ? $_POST['ver'] : '';
        if ($editPost && $cpVer !== '' && $cpVer !== pub_post_ver($editPost) && ($_POST['force'] ?? '') !== pub_post_ver($editPost)) { $cpClash = true; $errors[] = t('عدّل شخص آخر هذا المنشور بعد أن فتحته، فلم نحفظ شيئًا. اختر أدناه أي النسختين تبقى.'); }
        // 0) نسخة A/B مش بتعدّي على الموافقة: نقول بدل ما تضيع
        if (!$errors && trim((string)($_POST['ab_text'] ?? '')) !== '' && !in_array($old['mode'], ['schedule', 'now'], true)) $errors[] = t('اختبار A/B يعمل مع الجدولة أو النشر الآن فقط. غيّر طريقة النشر أو احذف النسخة (ب).');
        if (!$errors && trim((string)($_POST['ab_text'] ?? '')) !== '' && setting('post_approval_' . (int)ws('id'), '0') === '1' && !can('posts.manage') && $old['mode'] !== 'draft') $errors[] = t('اختبار A/B غير متاح للمنشورات التي تحتاج موافقة المدير. احذف النسخة (ب) أو اطلب من المدير النشر.');
        $media = [];
        if (!$errors && !empty($_FILES['media']['name'][0])) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $kmVid = false; foreach ((array)($_POST['keep_media'] ?? []) as $kj) { $kx = json_decode((string)$kj, true); if (is_array($kx) && ($kx['type'] ?? '') === 'video' && preg_match('~^https://~i', (string)($kx['url'] ?? '')) && mb_strlen((string)$kx['url']) <= 2048) $kmVid = true; } // فيديو رُفع مباشرة: لا نرفع نسخة ثانية منه من حقل الملفات
            foreach ($_FILES['media']['tmp_name'] as $i => $tmp) {
                $code = $_FILES['media']['error'][$i];
                if ($code === UPLOAD_ERR_NO_FILE) continue;
                if ($code !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
                    $errors[] = in_array($code, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? t('الملف «%s» أكبر من الحد المسموح للرفع (%s ميجا).', $_FILES['media']['name'][$i], (string)max(1, (int)floor((function_exists('media_max_bytes') ? media_max_bytes() : 2097152) / 1048576)))
                        : ($code === UPLOAD_ERR_PARTIAL ? t('انقطع رفع الملف «%s» قبل اكتماله. أعد المحاولة.', $_FILES['media']['name'][$i]) : t('فشل رفع ملف "%s".', $_FILES['media']['name'][$i]));
                    continue;
                }
                $mime = $finfo->file($tmp);
                if ($kmVid && ($allowedMime[$mime] ?? '') === 'video') { $cpVidSkip = true; continue; }
                if (!isset($allowedMime[$mime])) {
                    $errors[] = t('نوع الملف "%s" غير مدعوم.', $_FILES['media']['name'][$i]);
                    continue;
                }
                try {
                    $name = preg_replace('/[^\w.\-]+/u', '_', basename($_FILES['media']['name'][$i]));
                    $media[] = ['type' => $allowedMime[$mime], 'url' => $z->uploadFile($tmp, $name, $mime), '_k' => 'f:' . $i]; $cpUp = true;
                    media_capture($tmp, (string)$_FILES['media']['name'][$i], t('المنشورات'));
                } catch (ZernioException $ex) {
                    $errors[] = pub_err_text($ex->getMessage());
                }
            }
        }
        if (!empty($cpVidSkip)) flash('info', t('تجاهلنا نسخة الفيديو المرسلة مع النموذج لأن الفيديو رُفع مباشرة من قبل.'));
        if (count(array_unique((array)($_POST['ai_media'] ?? []))) > 4) flash('info', t('أُضيفت أول 4 صور من صور الذكاء الاصطناعي فقط.'));
        if (count(array_unique(array_map('intval', (array)($_POST['lib_media'] ?? [])))) > 10) flash('info', t('أُضيفت أول 10 ملفات من مكتبة الوسائط فقط.'));
        if (count((array)($_POST['extra_when'] ?? [])) > 60) flash('info', t('الحد الأقصى 60 موعدًا إضافيًّا، وتجاهلنا الزائد.'));
        // صور Higgsfield: بننزلها ونرفعها لأن روابطها بتنتهي بعد 7 أيام
        // صور من مكتبة الذكاء الاصطناعي بتاعة الشركة
        foreach (array_slice(array_unique((array)($_POST['ai_media'] ?? [])), 0, 4) as $n) {
            $n = (string)$n;
            $path = hf_lib_dir((int)ws('id')) . '/' . $n;
            if ($errors || !hf_lib_valid($n) || !is_file($path)) continue;
            try {
                $mime = (string)mime_content_type($path);
                $media[] = ['type' => substr($n, -4) === '.mp4' ? 'video' : 'image', 'url' => $z->uploadFile($path, 'ai-' . $n, $mime), '_k' => 'a:' . $n];
            } catch (Throwable $ex) { $errors[] = pub_err_text($ex->getMessage()); }
        }
        // ملفات من مكتبة الوسائط (بتترفع لزيرنيو مرة واحدة ويتحفظ رابطها)
        foreach (array_slice(array_unique(array_map('intval', (array)($_POST['lib_media'] ?? []))), 0, 10) as $mid) {
            if ($errors || !$mid || !($mr = media_get((int)ws('id'), $mid))) continue;
            $kind = media_kind((string)$mr['mime']); if (!in_array($kind, ['image', 'video'], true) && $mr['mime'] !== 'application/pdf') continue;
            try { $media[] = ['type' => $kind === 'doc' ? 'document' : $kind, 'url' => media_public_url($z, (int)ws('id'), $mid, 'post', mb_substr((string)$old['content'], 0, 80)), '_k' => 'l:' . $mid] + ($kind === 'image' && is_string($_POST['lib_alt'][$mid] ?? null) && trim($_POST['lib_alt'][$mid]) !== '' ? ['altText' => mb_substr(trim($_POST['lib_alt'][$mid]), 0, 300)] : []); } catch (Throwable $ex) { $errors[] = pub_err_text($ex->getMessage()); }
        }
        // ميديا جاهزة (روابط https): منشور معدّل (الموجود) أو فيديو مرفوع مباشرة على التخزين للمنشور الجديد
        { $keep = []; foreach (array_slice((array)($_POST['keep_media'] ?? []), 0, 10) as $km) { $km = json_decode((string)$km, true); if (is_array($km) && preg_match('~^https://~i', (string)($km['url'] ?? '')) && mb_strlen((string)($km['url'] ?? '')) <= 2048) { $k = array_intersect_key($km, array_flip(['type', 'url', 'altText', 'thumbnail'])); $k['type'] = in_array((string)($k['type'] ?? ''), ['image', 'video', 'document'], true) ? $k['type'] : 'image'; $k['_k'] = 'k:' . $k['url']; $keep[] = $k; } } if ($keep) $media = array_merge($keep, $media); }
        // الترتيب الذي رآه في المعاينة هو ترتيب النشر. وما لم يُذكر يأتي بعده بترتيبه
        { $ord = array_flip(array_slice(array_values(array_filter((array)($_POST['media_order'] ?? []), 'is_string')), 0, 40)); $at = 0; foreach ($media as &$m1) $m1['_o'] = [$ord[$m1['_k'] ?? ''] ?? 99, $at++]; unset($m1); usort($media, function ($a, $b) { return $a['_o'] <=> $b['_o']; }); foreach ($media as &$m1) unset($m1['_o'], $m1['_k']); unset($m1); }
        { $uq = []; foreach ($media as $m0) { $k0 = (string)($m0['url'] ?? ''); if ($k0 === '' || !isset($uq[$k0])) $uq[$k0 === '' ? 'n' . count($uq) : $k0] = $m0; } $media = array_values($uq); $nM0 = count($media); $media = Zernio::uniqueMedia($media); if (count($media) < $nM0) flash('info', t('رُفع الفيديو نفسه أكثر من مرة، فأبقينا نسخة واحدة منه.')); } // الملف نفسه لا يُرسل مرتين (استرجاع المسودة مع إعادة الصفحة كان يكرره)
        $mSkip = $errors && !empty($vMore); // خطأ سابق أوقف رفع الملفات: لا نقول «يحتاج صورة» والصورة مرفقة
        if ($old['content'] === '' && !$media && !$mSkip) $errors[] = t('اكتب نص المنشور أو ارفع صورة/فيديو.');
        // قواعد الوسائط لكل منصة (مشتركة مع أدوات النشر): تُطبَّق هنا وفي «افحص بس»
        $mTypes = array_map(function ($m) { return (string)($m['type'] ?? ''); }, $media); $hasVideo = in_array('video', $mTypes, true);
        $plNames = array_values(array_unique(array_map(function ($x) { return (string)($x['platform'] ?? ''); }, $platforms)));
        if ($old['mode'] !== 'draft' && !$mSkip) {
            foreach (mcp_post_media_errors($mTypes, $plNames) as $e0) $errors[] = $e0;
            if (!$errors && $platforms && $media && $vLate) { try { $v2 = pub_validate_post($z, ['content' => $old['content'], 'platforms' => $platforms, 'mediaItems' => $media]); if (is_array($v2) && empty($v2['valid']) && !empty($v2['errors'])) { $validation = $v2; $errors[] = t('خدمة النشر لقت مشاكل في المنشور، راجعها تحت.'); } } catch (Throwable $ex) { error_log('compose revalidate: ' . $ex->getMessage()); $errors[] = $ex instanceof ZernioException ? pub_err_text($ex->getMessage()) : t('تعذّر فحص المنشور الآن. حاول مرة أخرى بعد دقيقة.'); } }
        }
        $payload = ['content' => $old['content'], 'platforms' => $platforms, 'timezone' => site_timezone()];
        if ($media) $payload['mediaItems'] = $media;
        foreach ($payload['platforms'] as &$pt) if (!empty($pt['platformSpecificData']['threadItems'][0])) { if ($media) $pt['platformSpecificData']['threadItems'][0]['mediaItems'] = array_slice($media, 0, 4); else unset($pt['platformSpecificData']['threadItems'][0]['mediaItems']); } unset($pt); $platforms = $payload['platforms']; // صور التغريدة الأولى هي صور المنشور الحالية
        if ($old['mode'] === 'now' && $hasVideo) {
            // فيديو + «انشر الآن»: Zernio بيعالج الفيديو جوّه نفس الطلب فالصفحة بتعلق لحد الـ timeout.
            // بنجدوله بعد دقيقة بدل كده: نفس النتيجة، والمعالجة بتحصل في الخلفية زي الطابور.
            $payload['scheduledFor'] = (new DateTime('now +1 minute', new DateTimeZone(site_timezone())))->format('Y-m-d\TH:i:s');
        } elseif ($old['mode'] === 'now') {
            $payload['publishNow'] = true;
        } elseif ($old['mode'] === 'draft') {
            $payload['isDraft'] = true;
        } elseif ($old['mode'] === 'queue') {
            // الطابور لازم يكون متعرّف بمواعيد في Zernio، وإلا بيرجّع 403. نتحقق الأول ونوجّه المستخدم بدل الخطأ الخام.
            if (!$profileId) {
                $errors[] = t('الشركة دي لسه مش مربوطة بخدمة النشر، فمش ممكن استخدام الطابور.');
            } else {
                $qs = null;
                $qGone = false; try { $qa = pub_queues($z, (string)$profileId); $qs = pub_queue_ready($qa) ?? []; if ($qs && $old['qid'] !== '') { $qw = array_values(array_filter($qa, function ($q) use ($old) { return (string)($q['_id'] ?? '') === $old['qid'] && pub_queue_ready([$q]); })); if ($qw) $qs = $qw[0]; else $qGone = true; } } catch (Throwable $e) { $qs = null; }
                if ($qs === null) {
                    $errors[] = t('تعذّر قراءة مواعيد الطابور الآن. حاول تاني بعد دقائق، أو اختر «جدولة» لوقت محدد.');
                } elseif (!$qs) {
                    $cpNoQueue = true; // نعرض بانر واضح بزرار يوجّه المستخدم لصفحة مواعيد الطابور
                    $errors[] = can('posts.manage') ? t('لا يوجد طابور مفعّل له مواعيد. فعّل الطابور أو أضف مواعيده، أو اختر «جدولة».') : t('لا توجد مواعيد للطابور بعد. اطلب من مدير المنشورات تحديدها، أو اختر «جدولة» لوقت محدد.');
                } elseif ($qGone) { $errors[] = t('الطابور الذي اخترته متوقف أو حُذف. اختر طابورًا آخر.');
                } else {
                    $payload['queuedFromProfile'] = $profileId; if (empty($qs['isDefault']) && !empty($qs['_id'])) $payload['queueId'] = (string)$qs['_id']; // الطابور الأساسي متوقف: نستخدم المفعّل
                }
            }
        } else {
            $dt = cp_when((string)$old['when']);
            // الخطأ اتضاف خلاص في الفحص الرخيص فوق؛ هنا بنبني scheduledFor بس (ومنضيفش الخطأ تاني عشان مايتكررش)
            if (!$dt) {
                if (!$errors) $errors[] = t('اختار تاريخ ووقت النشر.');
            } elseif ($dt < new DateTime('now', new DateTimeZone(site_timezone()))) {
                if (!$errors) $errors[] = t('وقت النشر لازم يكون في المستقبل.');
            } else {
                $payload['scheduledFor'] = $dt->format('Y-m-d\TH:i:s');
            }
        }
        // خدمة النشر لا تعيد النشر على يوتيوب وتيك توك
        $recNo = array_values(array_intersect($plNames, ['youtube', 'tiktok']));
        if (!empty($old['rec']['on']) && $old['mode'] !== 'draft' && $recNo) { if (count($recNo) === count($plNames)) { $errors[] = t('إعادة النشر التلقائي غير متاحة ليوتيوب وتيك توك. أوقفها من «خيارات إضافية».'); } else $cpRecNote = true; }
        if ($editId !== '' && empty($old['rec']['on']) && !empty($editPost['recycling']['enabled'])) $payload['recycling'] = ['enabled' => false]; // أُوقفت أثناء التعديل
        if (!empty($old['rec']['on']) && $old['mode'] !== 'draft') {
            $gap = max(1, min(52, (int)($old['rec']['gap'] ?? 1))); $old['rec']['count'] = min(50, max(0, (int)($old['rec']['count'] ?? 0)));
            $rec = ['enabled' => true, 'gap' => $gap, 'gapFreq' => ($old['rec']['freq'] ?? '') === 'week' ? 'week' : 'month'];
            if ((int)($old['rec']['count'] ?? 0) > 0) $rec['expireCount'] = (int)$old['rec']['count'];
            $rc1 = $editId !== '' ? (array)($editPost['recycling'] ?? []) : []; // عند التعديل تُرسل إعادة النشر فقط إن تغيّرت
            if (empty($rc1['enabled']) || max(1, (int)($rc1['gap'] ?? 1)) !== $gap || (($rc1['gapFreq'] ?? '') === 'week' ? 'week' : 'month') !== $rec['gapFreq'] || (int)($rc1['expireCount'] ?? 0) !== (int)($rec['expireCount'] ?? 0)) $payload['recycling'] = $rec;
        }

        // مواعيد إضافية لنفس المنشور (جدولة بس): لازم تبقى في المستقبل ومش مكررة
        $extraAt = [];
        if (!$errors && $old['mode'] === 'schedule') {
            $tz = new DateTimeZone(site_timezone());
            $main = $payload['scheduledFor'] ?? '';
            foreach ($old['extra'] as $x) {
                if (($e0 = cp_extra_err($x)) !== null) { $errors[] = $e0; continue; }
                $dt = cp_when($x);
                $f = $dt->format('Y-m-d\TH:i:s');
                if ($f !== $main && !in_array($f, $extraAt, true)) $extraAt[] = $f; else $cpDupX = true;
            }
        }
        if (!empty($cpDupX)) flash('info', t('تجاهلنا موعدًا إضافيًّا مكررًا.'));
        $pn = preg_replace('/[^a-f0-9]/', '', (string)($_POST['_pn'] ?? '')); $cpLate = $cpLate ?? false;
        // المنشور مسحوب من المخزون: يُحجز أثناء الإرسال ثم يغادر المخزون برقمه وحالته
        $cpBank = function (string $type, string $at, callable $send, string $self = '') use ($z) { $bid = (int)($_POST['bank_id'] ?? 0); return $bid > 0 && function_exists('cpl_take') ? cpl_take($z, $bid, $type, $at, $send, $self) : $send(); };
        // نص النسخة (ب) يُفحص قبل نشر الأصل، لا بعده
        if (!$errors && $platforms && trim((string)($_POST['ab_text'] ?? '')) !== '' && in_array($old['mode'], ['schedule', 'now'], true)) $cpAbCheck($platforms, $media);
        // #13: لو الموافقة مفعّلة والموظف مش مدير، المنشور بيتحفظ مسودة ومستني موافقة المدير
        if (!$errors && setting('post_approval_' . (int)ws('id'), '0') === '1' && !can('posts.manage') && $old['mode'] !== 'draft') {
            if ($pn !== '' && in_array($pn, (array)($_SESSION['cp_pn'] ?? []), true)) { flash('info', t('أُرسل الطلب من قبل، ومنعنا نسخة مكررة.')); redirect(url('approvals')); }
            $r = null; $apOk = false;
            try {
                $want = $old['mode'] === 'now' ? 'now' : ($old['mode'] === 'queue' ? 'queue' : (string)($payload['scheduledFor'] ?? ''));
                $draft = $payload; unset($draft['publishNow'], $draft['scheduledFor'], $draft['queuedFromProfile'], $draft['queueId'], $draft['recycling']); $draft['isDraft'] = true;
                $r = $cpBank('approval', '', function () use ($z, $draft) { return ps_create($z, $draft); }); ZernioMulti::keepFirst($z, $r);
                db()->prepare('INSERT INTO post_approvals (workspace_id, user_id, draft_id, payload, extra, want) VALUES (?, ?, ?, ?, ?, ?)')->execute([(int)ws('id'), (int)(current_user()['id'] ?? 0) ?: null,
                    (string)($r['post']['_id'] ?? ''), json_encode($payload, JSON_UNESCAPED_UNICODE), json_encode($extraAt), $want]); $apOk = true;
                if ($pn !== '') $_SESSION['cp_pn'] = array_slice(array_merge((array)($_SESSION['cp_pn'] ?? []), [$pn]), -20);
                if (function_exists('crm_notify')) foreach (ws_approvers() as $u) crm_notify($u, null, 'approval', ['📝 منشور جديد مستني موافقتك من %s', (string)(current_user()['name'] ?? '')]);
                log_activity('post.approval_request', json_encode(['v' => 2, 'mode' => $old['mode'], 'plat' => array_values(array_unique(array_column($platforms, 'platform'))), 'n' => count($platforms), 'text' => mb_substr(trim((string)preg_replace('/\s+/u', ' ', $old['content'])), 0, 160), 'at' => $old['mode'] === 'schedule' ? $want : ''], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
                flash('success', $old['mode'] === 'now' ? t('أُرسل إلى المدير للموافقة، وسيُنشر فور موافقته.') : ($old['mode'] === 'queue' ? t('أُرسل إلى المدير للموافقة، وسيأخذ أقرب موعد فارغ في الطابور بعد موافقته.') : t('أُرسل إلى المدير للموافقة. سيُنشر في الموعد الذي اخترته بعد الموافقة.')));
                redirect(url('approvals', ['cpd' => (int)ws('id') . '_' . (int)(current_user()['id'] ?? 0)])); /* المسودة المحلية تتمسح: المنشور اتبعت للموافقة */
            } catch (ZernioException $ex) { $errors[] = pub_err_text($ex->getMessage()); }
            catch (Throwable $ex) { error_log('compose approval: ' . $ex->getMessage());
                if ($apOk) { flash('success', t('أُرسل الطلب إلى المدير للموافقة.')); redirect(url('approvals')); } // حُفظ الطلب، والخطأ في خطوة بعده
                $did = (string)($r['post']['_id'] ?? ''); $gone = $did === ''; for ($k = 0; $k < 2 && !$gone; $k++) { try { $z->deletePost($did); $gone = true; } catch (ZernioException $e2) { $gone = (int)$e2->status === 404; } } // لا تبقى مسودة بلا طلب
                $errors[] = $gone ? t('لم يُرسل المنشور للموافقة. حاول مرة أخرى.') : t('تعذّر إرسال المنشور للموافقة. إن ظهرت مسودة له في المنشورات فاحذفها ثم أعد المحاولة.'); }
        }
        if ($editPost) { $own = false; $myIds = []; foreach ($accounts as $a0) $myIds[(string)$a0['_id']] = 1; $pp = is_array($editPost['profileId'] ?? null) ? (string)($editPost['profileId']['_id'] ?? '') : (string)($editPost['profileId'] ?? ''); if ($pp !== '' && $profileId && $pp === (string)$profileId && acc_allowed() === null) $own = true; foreach ((array)($editPost['platforms'] ?? []) as $pl) if (isset($myIds[pub_acc_id($pl['accountId'] ?? '')])) $own = true; if (!$own) { flash('error', t('هذا المنشور لا يخص حساباتك.')); redirect(url('posts')); } }
        if (!$errors && $editId !== '' && ($extraAt || trim((string)($_POST['ab_text'] ?? '')) !== '')) $errors[] = t('التكرار ونسخة A/B غير متاحين عند تعديل منشور موجود. احذفهما أو أنشئ منشورًا جديدًا.');
        if (!$errors && $editId !== '') {
            try {
                $byNow = []; foreach ($accounts as $a) $byNow[(string)$a['_id']] = $a; $chosen = array_flip(array_map(function ($x) { return (string)$x['accountId']; }, $platforms));
                foreach ((array)($editPost['platforms'] ?? []) as $pl) { $aid = pub_acc_id($pl['accountId'] ?? ''); if ($aid !== '' && !isset($chosen[$aid]) && !isset($byNow[$aid])) $platforms[] = $pl; } // حسابات محتاجة إعادة ربط تفضل زي ما هي
                $payload['platforms'] = $platforms; if (isset($payload['scheduledFor'])) { $u = new DateTime((string)$payload['scheduledFor'], new DateTimeZone(site_timezone())); $u->setTimezone(new DateTimeZone('UTC')); $payload['scheduledFor'] = $u->format('Y-m-d\TH:i:s.000\Z'); }
                if (!$media) $payload['mediaItems'] = [];
                $payload['isDraft'] = $old['mode'] === 'draft';
                $ru = $cpBank($old['mode'], (string)$old['when'], function () use ($z, $editId, $payload, $editPost) { $u1 = pub_update_post($z, $editId, $payload, $editPost); return ['post' => ['_id' => $editId] + (array)($u1['post'] ?? $u1)]; }, $editId); $ruSt = (string)($ru['post']['status'] ?? ($ru['status'] ?? ''));
                ps_log_edit('post.update', $editId, ['platforms' => $platforms] + (array)$editPost, $old['content'], (string)($payload['scheduledFor'] ?? ''), $old['mode'] === 'queue' ? 'queue' : '');
                if ($z instanceof ZernioMulti && $z->joined) flash('info', t('كان على %s منشور في الموعد نفسه، فجمعناه مع هذا المنشور وبقي نصه كما هو. عدّله من «تعديل المنشور».', implode('، ', array_unique($z->joined))));
                flash('success', $old['mode'] !== 'now' ? t('تم حفظ التعديلات.') : (in_array($ruSt, ['published', 'publishing'], true) ? t('تم حفظ التعديلات ونشر المنشور.') : t('حُفظت التعديلات وأُرسل المنشور للنشر. تابع حالته في صفحة المنشورات.')));
                redirect($cpRet !== '' ? $cpRet : url('posts'));
            } catch (ZernioException $ex) { $errors[] = pub_err_text($ex->getMessage()); }
            catch (Throwable $ex) { error_log('compose update: ' . $ex->getMessage()); $errors[] = t('حدثت مشكلة أثناء حفظ التعديلات. حاول مرة أخرى.'); }
        }
        if (!$errors && $editId === '') {
            // حماية من النشر المكرر: لو نفس الفورم اتبعت قبل كده (refresh بعد نشر ناجح) مننشرش نسخة تانية.
            // الـ nonce بيتسجّل بعد نجاح النشر بس، فإعادة المحاولة بعد فشل بتشتغل عادي (الصفحة بترجع بـ nonce جديد).
            if ($pn !== '' && in_array($pn, (array)($_SESSION['cp_pn'] ?? []), true)) { flash('info', t('المنشور اتبعت خلاص — منعنا نسخة مكررة.')); redirect(url('posts')); }
            if ($extraAt) { @set_time_limit(60 + 5 * count($extraAt)); @ignore_user_abort(true); } // كل تكرار = منشور منفصل، ويكتمل الإنشاء ولو انقطع اتصال المتصفح
            try {
                $r = $cpBank($old['mode'], (string)($payload['scheduledFor'] ?? ''), function () use ($z, $payload, $old, $hasVideo, $cpLate) { return ps_create($z, $payload, ($old['mode'] === 'now' && $hasVideo) || !empty($cpLate)); });
                if (!empty($r['twin'])) flash('info', t('كان المنشور قد أُنشئ رغم انقطاع الرد، فلم نكرره.'));
                if ($pn !== '') $_SESSION['cp_pn'] = array_slice(array_merge((array)($_SESSION['cp_pn'] ?? []), [$pn]), -20); // اتسجّل بعد النجاح: refresh مش هينشر تاني
                $newId = $r['post']['_id'] ?? '';
                $allIds = array_values(array_filter(array_map(function ($x) { return (string)($x['post']['_id'] ?? ''); }, !empty($r['posts']) ? (array)$r['posts'] : [$r])));
                $qAt = '';
                if ($old['mode'] === 'queue') { // الموعد الذي حجزه الطابور يظهر بعد الإضافة وفي سجل النشر
                    $qAt = (string)($r['post']['scheduledFor'] ?? ''); if ($qAt === '' && $newId !== '') { try { $qAt = (string)(pub_get_post($z, (string)$newId)['scheduledFor'] ?? ''); } catch (Throwable $e) {} }
                    if ($qAt !== '') { try { $qAt = (new DateTime($qAt, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(site_timezone()))->format('Y-m-d\TH:i:s'); } catch (Throwable $e) { $qAt = ''; } }
                }
                if ($old['mode'] !== 'draft' && ($hT = pub_text_hash((string)$old['content'])) !== '') { // للتنبيه إلى تكرار النشر
                    $rk = 'cp_recent_' . (int)ws('id');
                    try { setting_json_edit($rk, function (array $rl) use ($hT, $old) { $rl = array_values(array_filter($rl, function ($x) { return is_array($x) && ($x['t'] ?? 0) > time() - 172800; })); $rl[] = ['h' => $hT, 'a' => array_values($old['accounts']), 't' => time()]; return array_slice($rl, -60); }); } catch (Throwable $e) { error_log('cp_recent: ' . $e->getMessage()); }
                }
                $made = 1; $abMade = 0; $extraFail = [];
                // #27 A/B: نسخة B بنص تاني على نفس الحسابات بعد عدد ساعات، والنتيجة بتظهر في التحليلات
                $abText = trim((string)($_POST['ab_text'] ?? ''));
                if ($abText !== '' && in_array($old['mode'], ['schedule', 'now'], true)) {
                    try {
                        $gapH = max(1, min(168, (int)($_POST['ab_gap'] ?? 24)));
                        $baseT = $old['mode'] === 'now' ? new DateTime('now', new DateTimeZone(site_timezone())) : new DateTime((string)$payload['scheduledFor'], new DateTimeZone(site_timezone()));
                        $bp = $payload; unset($bp['publishNow'], $bp['recycling']); $bp['content'] = mb_substr($abText, 0, 10000);
                        $bp['scheduledFor'] = (clone $baseT)->modify("+$gapH hours")->format('Y-m-d\TH:i:s');
                        foreach ($bp['platforms'] as &$bpl) unset($bpl['customContent']); unset($bpl);
                        $rb = ps_create($z, $bp, $old['mode'] === 'now'); $made++; $abMade = 1;
                        try { db()->prepare('INSERT INTO post_ab (workspace_id, a_id, b_id, a_text, b_text, gap_hours) VALUES (?, ?, ?, ?, ?, ?)')->execute([(int)ws('id'), (string)$newId, (string)($rb['post']['_id'] ?? ''), mb_substr($old['content'], 0, 500), mb_substr($abText, 0, 500), $gapH]); }
                        catch (Throwable $ex) { error_log('compose ab log: ' . $ex->getMessage()); flash('info', t('جُدولت النسخة (ب)، لكن تعذّر تسجيل المقارنة، فلن تظهر نتيجتها في التحليلات. لا تُعد إنشاءها.')); }
                        if (array_filter($payload['platforms'], function ($x) { return !empty($x['customContent']); })) flash('info', t('النسخة (ب) تُنشر بنصها على كل الحسابات، دون النص المخصص لكل حساب.'));
                    } catch (ZernioException $ex) { flash('error', ps_sure_fail($ex) ? t('لم تُنشأ النسخة (ب): %s', pub_err_text($ex->getMessage())) : t('لم نتأكد من إنشاء النسخة (ب). راجع صفحة المنشورات قبل أن تعيدها حتى لا تتكرر.')); }
                    catch (Throwable $ex) { error_log('compose ab: ' . $ex->getMessage()); flash('error', t('لم تُنشأ النسخة (ب): %s', t('حدثت مشكلة. حاول مرة أخرى.'))); } // المنشور الأساسي أُنشئ: لا نعرضه كفشل نشر
                }
                $cpFinish = function (array $xt) use (&$old, &$payload, &$made, $newId, $allIds, $platforms, $hasVideo, $extraAt, $media, $r, $qAt) {
                    $_SESSION['cp_state'] = $allIds;
                    $_SESSION['cp_done'] = $xt + ['id' => $newId, 'mode' => ($old['mode'] === 'now' && !empty($hasVideo)) ? 'nowv' : $old['mode'], 'n' => $made, 'when' => (string)($payload['scheduledFor'] ?? $qAt), 'more' => $extraAt, 'parts' => count($allIds), 'rows' => $old['mode'] === 'now' ? pub_result_rows($r) : [],
                        'text' => mb_substr($old['content'], 0, 4000), 'acc' => $old['accounts'], 'count' => count($platforms), 'media' => $media, 'opt' => $old['opt']];
                };
                if (!empty($cpLate)) flash('info', t('مضى الموعد أثناء رفع الملفات، فجدولناه بعد دقيقتين.'));
                if (!empty($cpRecNote)) flash('info', t('إعادة النشر التلقائي غير متاحة ليوتيوب وتيك توك، فقد لا يُعاد نشر المنشور عليهما.'));
                if ($old['mode'] === 'now' && !empty($hasVideo)) try { setting_json_edit('cp_nowv_' . (int)ws('id'), function (array $m) use ($allIds) { $m = array_filter($m, function ($t) { return (int)$t > time() - 1800; }); foreach ($allIds as $i) $m[(string)$i] = time(); return $m; }); } catch (Throwable $e) { error_log('cp_nowv: ' . $e->getMessage()); } // تعرضه صفحة المنشورات «قيد المعالجة» لا «مجدول»
                $xPl = array_diff_key($payload, ['recycling' => 1, 'scheduledFor' => 1]); // النسخ الإضافية ليست سلسلة تكرار جديدة
                $xLog = function (int $n) use ($old, $newId, $platforms, $payload, $qAt, $media) { // سجل النشر: النص والمنصات والطريقة والموعد ورقم المنشور
                    log_activity('post.create_pro', json_encode(['v' => 2, 'mode' => $old['mode'], 'id' => (string)($newId ?? ''), 'plat' => array_values(array_unique(array_map(function ($x) { return (string)($x['platform'] ?? ''); }, $platforms))), 'n' => count($platforms),
                        'text' => mb_substr(trim(preg_replace('/\s+/u', ' ', (string)$old['content'])), 0, 160), 'at' => (string)($payload['scheduledFor'] ?? ($qAt ?? '')), 'x' => $n, 'media' => count($media ?? [])], JSON_UNESCAPED_UNICODE)); };
                $xBg = count($extraAt) > 1 && function_exists('fastcgi_finish_request');
                if ($xBg) try { cp_xrun_start((string)$newId, $xPl, $extraAt); } catch (Throwable $e) { error_log($e->getMessage()); $xBg = false; } // لم تُحفظ الخطة: ننشئها قبل الرد
                if ($xBg) { // مواعيد كثيرة: يُكمل الخادم إنشاءها بعد أن تفتح الصفحة، وتعرض الصفحة التقدّم
                    $xLog($made + count($extraAt)); $cpFinish(['run' => (string)$newId]); session_write_close();
                    header('Location: ' . url('compose', ['done' => 1])); while (ob_get_level()) ob_end_clean(); fastcgi_finish_request(); cp_xrun_go($z); exit;
                }
                foreach ($extraAt as $f) {
                    try { ps_create($z, ['scheduledFor' => $f] + $xPl); $made++; }
                    catch (ZernioException $ex) { $extraFail[] = substr($f, 0, 16) . ': ' . (ps_sure_fail($ex) ? pub_err_text($ex->getMessage()) : t('لم نتأكد من إنشائه. راجع صفحة المنشورات قبل أن تعيده.')); }
                    catch (Throwable $ex) { error_log('compose extra: ' . $ex->getMessage()); $extraFail[] = substr($f, 0, 16); }
                }
                $xLog($made);
                foreach ($extraFail as $m) flash('error', t('الميعاد الإضافي ماتعملش: %s', $m));
                $cpFinish([]);
                redirect(url('compose', ['done' => 1]));
            } catch (ZernioPartial $ex) { // وصل إلى بعض الحسابات: يبقى محددًا ما لم يصل وحده، فالإعادة لا تكرر النشر
                $got = ps_sent_accounts($ex); $nm = function (array $ids) use ($accounts) { $o = []; foreach ($accounts as $a) if (in_array((string)$a['_id'], $ids, true)) $o[] = ($a['displayName'] ?? $a['username'] ?? '') . ' (' . platform_label((string)$a['platform']) . ')'; return implode('، ', $o); };
                if ($got) { $old['accounts'] = array_values(array_diff($old['accounts'], $got)); log_activity('post.partial', json_encode(['v' => 2, 'mode' => $old['mode'], 'plat' => array_values(array_unique(array_filter(array_map(function ($i) use ($byId) { return (string)($byId[$i]['platform'] ?? ''); }, $got)))), 'to' => mb_substr($nm($got), 0, 400), 'text' => mb_substr(trim((string)preg_replace('/\s+/u', ' ', $old['content'])), 0, 160)], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)); $errors[] = t('وصل المنشور إلى: %1$s. وبقي: %2$s. أبقينا الباقي وحده محددًا لتعيد المحاولة.', $nm($got), $nm($old['accounts'])); }
                else $errors[] = $ex->getMessage();
            } catch (ZernioException $ex) {
                $errors[] = pub_err_text($ex->getMessage());
            } catch (Throwable $ex) {
                error_log('compose createPost: ' . $ex->getMessage());
                $errors[] = t('حدثت مشكلة أثناء النشر. تحقّق من الاتصال وحالة الخدمة ثم حاول مرة أخرى.');
            }
        }
        // منع تكرار نفس الرسالة قبل العرض (الباگ اللي كان بيظهر الرسالة مرتين)
        foreach (array_values(array_unique($errors)) as $m) flash('error', $m);
    }
}

// بعد خطأ تحقّق في منشور جديد: رجّع الوسائط اللي اترفعت بالفعل (keep_media) عشان الفيديو الكبير مايضيعش ويتعاد رفعه
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $done === null && !empty($media) && !empty($errors)) $editMedia = array_values($media);
elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $done === null && $_POST) {
    $km = [];
    foreach (array_slice((array)($_POST['keep_media'] ?? []), 0, 10) as $j) {
        $x = json_decode((string)$j, true);
        if (is_array($x) && preg_match('~^https://~i', (string)($x['url'] ?? '')) && mb_strlen((string)$x['url']) <= 2048) {
            $e = array_intersect_key($x, array_flip(['type', 'url', 'altText', 'thumbnail']));
            $e['type'] = in_array((string)($e['type'] ?? ''), ['image', 'video', 'document'], true) ? $e['type'] : 'image';
            $km[] = $e;
        }
    }
    if ($km || $editId !== '') $editMedia = $km; // في التعديل: ما أزاله المستخدم لا يعود بعد خطأ
}

if ($editPost) { $own = false; $myIds = []; foreach ($accounts as $a0) $myIds[(string)$a0['_id']] = 1; $pp = is_array($editPost['profileId'] ?? null) ? (string)($editPost['profileId']['_id'] ?? '') : (string)($editPost['profileId'] ?? ''); if ($pp !== '' && $profileId && $pp === (string)$profileId && acc_allowed() === null) $own = true; foreach ((array)($editPost['platforms'] ?? []) as $pl) if (isset($myIds[pub_acc_id($pl['accountId'] ?? '')])) $own = true; if (!$own) { flash('error', t('هذا المنشور لا يخص حساباتك.')); redirect(url('posts')); } }
$accDown = $accDown ?? []; $cpClash = !empty($cpClash); $cpRefill = $_SERVER['REQUEST_METHOD'] === 'POST' && !$done && empty($cpUp); // لم يُرفع ملف من الجهاز بعد: تعود ملفاته من النسخة المحلية
render($editId !== '' ? t('تعديل المنشور') : t('منشور جديد'), 'compose', function () use ($cpRet, $z, $accounts, $boards, $apiError, $old, $validation, $done, $editId, $editMedia, $cpNoQueue, $editQueued, $editPost, $accDown, $cpClash, $cpRefill) {
    if (!$z) { no_api_box(); return; }
    // Zernio مش متاح: الصفحة بتفضل شغالة (الكتابة والمسودة)، والنشر نفسه متوقف لحد ما يرجع
    if ($apiError) { error_box($apiError . ' ' . t('يمكنك كتابة منشورك الآن، وسيُحفظ كمسودة تلقائيًا.')); }
    if (!$accounts && !$apiError) {
        echo '<div class="card p-6">' . e($accDown ? t('كل حساباتك تحتاج إعادة ربط قبل النشر.') : t('لا توجد حسابات مربوطة.')) . ' <a class="link" href="' . e(url('accounts')) . '">' . e($accDown ? t('أعد ربطها') : t('اربط حسابًا أولًا')) . '</a></div>';
        return;
    }
    $defaultWhen = (new DateTime('@' . (int)(ceil((time() + 3600) / 900) * 900)))->setTimezone(new DateTimeZone(site_timezone()))->format('Y-m-d\TH:i'); // بعد ساعة على الأقل، لا بعد دقيقة
    $needAppr = setting('post_approval_' . (int)ws('id'), '0') === '1' && !can('posts.manage');
    $o = function ($acc, $k, $def = '') use ($old) { return $old['opt'][$acc][$k] ?? $def; };
    $posted = $_SERVER['REQUEST_METHOD'] === 'POST';
    // نوع المنشور يُستعاد بعد خطأ أو عند التعديل بدل الرجوع دائمًا إلى «منشور»
    $cpKind = in_array($_POST['cp_kind'] ?? '', ['post', 'story', 'reel'], true) ? $_POST['cp_kind'] : 'post';
    if (!$posted && $editId !== '') { $tys = array_filter(array_map(function ($o1) { return (string)($o1['type'] ?? ''); }, (array)$old['opt'])); if ($tys && count(array_unique($tys)) === 1) $cpKind = reset($tys) === 'story' ? 'story' : (reset($tys) === 'reel' ? 'reel' : 'post'); }
    // عند فتح منشور للتعديل تُقرأ الخانات من المنشور المحفوظ لا من الافتراضي
    $chk = function ($acc, $k, $def = true) use ($old, $posted, $editId) { return (($posted || ($editId !== '' && isset($old['opt'][$acc]))) ? !empty($old['opt'][$acc][$k]) : $def) ? 'checked' : ''; };
    ?>
    <?php if ($done):
        $dm = ['nowv' => t('يُنشر خلال دقيقة ✓ (الفيديو قيد المعالجة)'), 'now' => t('أُرسل إلى المنصات'), 'draft' => (int)($done['parts'] ?? 1) > 1 ? t('حُفظ في مسودات منفصلة ✓') : t('حُفظ كمسودة ✓'), 'schedule' => t('جُدول ✓'), 'queue' => t('أُضيف إلى الطابور ✓')][$done['mode']] ?? t('تم ✓');
        $times = array_filter(array_merge([$done['when']], $done['more'] ?? []));
        ?>
      <div id="cp-done" class="mb-5 rounded-2xl border border-lime-200 bg-gradient-to-br from-lime-50 to-white p-5" role="status">
        <div class="flex flex-wrap items-start gap-3">
          <span class="w-11 h-11 rounded-2xl bg-lime-500 text-white grid place-items-center text-xl shrink-0">✓</span>
          <div class="min-w-0 flex-1">
            <div class="font-bold text-ink-900 text-lg"><?= e($dm) ?><?php if ((int)$done['n'] > 1): ?> <span class="text-sm font-medium text-lime-700"><?= e(t('عدد المنشورات: %s', (int)$done['n'])) ?></span><?php endif; ?></div>
            <div class="text-sm text-ink-600 mt-0.5"><?= e(t('عدد الحسابات: %s', (int)$done['count'])) ?><?php if ($times): ?> · <span dir="ltr"><?= e(implode('  ·  ', array_map(function ($x) { $d = DateTime::createFromFormat('Y-m-d\\TH:i:s', (string)$x); return $d ? cp_hm($d, 'Y/m/d ') : (string)$x; }, array_slice($times, 0, 4)))) ?><?= count($times) > 4 ? ' …' : '' ?></span><?php endif; ?></div>
            <?php if ($done['mode'] === 'draft' && (int)($done['parts'] ?? 1) > 1): ?><p class="text-xs text-ink-600 mt-1"><?= e(t('حساباتك مربوطة بأكثر من اتصال، فلكل اتصال مسودة. انشر كل واحدة على حدة.')) ?></p><?php endif; ?>
            <?php if (in_array($done['mode'], ['now', 'nowv'], true)): ?><div id="cp-st-rows" class="flex flex-wrap gap-1.5 mt-2 text-xs" aria-live="polite"></div><?php endif; ?>
            <?php if (!empty($done['run'])): ?><p id="cp-xrun" class="text-xs font-medium text-lime-800 mt-2" role="status" data-run="<?= e($done['run']) ?>"><?= e(t('جارٍ إنشاء المواعيد الإضافية. يمكنك إغلاق الصفحة، فالإنشاء يستمر.')) ?></p><?php endif; ?>
            <?php if ($done['text'] !== ''): ?><p class="text-xs text-ink-500 mt-1 line-clamp-1" dir="auto"><?= e(mb_substr($done['text'], 0, 140)) ?></p><?php endif; ?>
          </div>
        </div>
        <div class="flex flex-wrap gap-2 mt-4">
          <button type="button" id="cp-again" class="btn-primary !text-sm">＋ <?= e(t('منشور آخر بالحسابات نفسها')) ?></button>
          <a class="btn-ghost !text-sm" href="<?= e(url('compose', ['dup_last' => 1])) ?>"><?= e(!empty($done['media']) ? t('كرّره بالنص والوسائط') : t('كرّره بالنص نفسه')) ?></a>
          <?php if ($done['id']): ?><a class="btn-ghost !text-sm" href="<?= e(url('post_edit', ['id' => $done['id']])) ?>"><?= e(t('افتح المنشور')) ?></a><?php endif; ?>
          <a class="btn-ghost !text-sm" href="<?= e(url('posts', ['view' => 'cal'])) ?>"><?= e(t('التقويم')) ?></a>
        </div>
      </div>
    <?php endif; ?>
    <?php if ($validation && (!empty($validation['errors']) || !empty($validation['warnings']))): ?>
      <div class="card p-4 mb-5 space-y-1 text-sm">
        <?php foreach ($validation['errors'] ?? [] as $v): ?><p class="text-red-700">✕ <b><?= e(platform_label((string)($v['platform'] ?? ''))) ?>:</b> <?= e(pub_err_text((string)($v['error'] ?? ''))) ?></p><?php endforeach; ?>
        <?php foreach ($validation['warnings'] ?? [] as $v): ?><p class="text-amber-700">! <b><?= e(platform_label((string)($v['platform'] ?? ''))) ?>:</b> <?= e($v['warning'] ?? '') ?></p><?php endforeach; ?>
      </div>
    <?php endif; ?>
    <div class="ui-head"><p><?= e(t('اكتب مرة واحدة، وانشر على كل حساباتك بالصيغة المناسبة لكل منصة، الآن أو في الموعد الذي تختاره.')) ?></p><?php pa_start(); ?><div class="psx-acts"><a href="<?= e(url('posts')) ?>" class="btn-ghost !h-10"><?= e(t('كل المنشورات')) ?></a><a href="<?= e(url('posts', ['view' => 'cal'])) ?>" class="btn-ghost !h-10"><?= ui_icon('calendar', 'w-4 h-4') ?><?= e(t('التقويم')) ?></a></div><?php pa_end(); ?></div>
    <form method="post" enctype="multipart/form-data" data-no-ajax class="cpx grid lg:grid-cols-[minmax(0,1fr)_360px] xl:grid-cols-[minmax(0,1fr)_400px] gap-6 pb-4">
      <?= csrf_field() ?><input type="hidden" name="sent_at" value=""><input type="hidden" name="_pn" value="<?= e(bin2hex(random_bytes(8))) ?>"><?php if ($editId !== ''): ?><input type="hidden" name="edit_id" value="<?= e($editId) ?>"><input type="hidden" name="ret" value="<?= e($cpRet) ?>"><input type="hidden" name="ver" value="<?= e($posted && is_string($_POST['ver'] ?? null) ? $_POST['ver'] : pub_post_ver((array)$editPost)) ?>"><input type="hidden" name="force" value=""><?php endif; ?>
      <div class="space-y-6 min-w-0">
        <?php if ($cpClash): $cw = !empty($editPost['scheduledFor']) ? fmt_date((string)$editPost['scheduledFor'], 'd/m/Y h:i A') : t('مسودة'); ?>
        <section class="rounded-xl border border-amber-200 bg-amber-50 text-amber-900 text-sm p-4" id="cp-clash" aria-labelledby="cp-clash-h">
          <h2 id="cp-clash-h" class="font-bold"><?= e(t('النسخة المحفوظة الآن من زميلك')) ?></h2>
          <p class="mt-1"><bdi><?= e($cw) ?></bdi> · <?= e(t('عدد الحسابات: %s', count((array)($editPost['platforms'] ?? [])))) ?> · <?= e(t('عدد الوسائط: %s', count((array)($editPost['mediaItems'] ?? [])))) ?></p>
          <p class="mt-2 whitespace-pre-wrap break-words max-h-48 overflow-auto rounded-lg bg-white/60 p-2" dir="auto"><?= e((string)($editPost['content'] ?? '')) ?></p>
          <p class="mt-2"><?= e(t('نسختك هي الظاهرة في النموذج أدناه، ولم تُحفظ بعد.')) ?></p>
          <div class="flex flex-wrap gap-2 mt-3"><a class="btn-ghost" href="<?= e(url('compose', ['edit' => $editId] + ($cpRet !== '' ? ['ret' => $cpRet] : []))) ?>"><?= e(t('خذ نسخة زميلك')) ?></a>
            <button type="button" class="btn-primary" data-ux="force" data-ux-v="<?= e(pub_post_ver((array)$editPost)) ?>"><?= e(t('احفظ نسختي بدلها')) ?></button></div>
        </section><?php endif; ?>
        <?php if ($editId !== ''): ?><div class="rounded-2xl border border-brand-200 bg-brand-50 text-brand-900 px-4 py-3 text-sm flex flex-wrap items-center gap-2"><?= ui_icon('edit', 'w-4 h-4') ?><b><?= e(t('أنت تعدّل منشورًا موجودًا')) ?></b><span class="text-brand-700"><?= e(t('عند الحفظ يُحدَّث المنشور نفسه ولا يُنشأ منشور جديد.')) ?></span><a class="link ms-auto" href="<?= e($cpRet !== '' ? $cpRet : url('posts')) ?>"><?= e(t('إلغاء التعديل')) ?></a><?php if (($editPost['status'] ?? '') === 'failed'): ?><p class="w-full text-xs text-brand-700"><?= e(t('فشل نشر هذا المنشور. أصلح السبب، ثم اختر موعدًا جديدًا أو «نشر فوري».')) ?></p><?php endif; ?><?php if ($editQueued): ?><p class="w-full text-xs text-brand-700"><?= e(t('أخذ هذا المنشور موعده من الطابور. إن غيّرت الموعد، يُنشر في الموعد الجديد ويبقى موعد الطابور فارغًا لغيره.')) ?></p><?php endif; ?></div><?php endif; ?>
        <div class="card p-5 space-y-4">
          <div class="flex items-center gap-2"><b class="text-ink-900"><?= e(t('نص المنشور')) ?></b><span id="cp-stack" class="flex items-center -space-x-2 rtl:space-x-reverse ms-2"></span><span class="ms-auto text-[11px] text-ink-400 tabular-nums"><span id="charCount">0</span> <?= e(t('حرف')) ?></span></div>
          <div class="flex flex-wrap items-center gap-2"><div id="cp-kind" class="inline-flex rounded-xl bg-ink-100 p-1 text-sm" role="radiogroup" aria-label="<?= e(t('نوع المنشور')) ?>">
            <?php foreach (['post' => [t('منشور'), 'file'], 'story' => [t('ستوري'), 'clock'], 'reel' => [t('ريلز'), 'film']] as $k => [$l, $ic]): ?><label class="cp-kind flex items-center gap-1.5 rounded-lg px-3 py-1.5 cursor-pointer text-ink-600 transition has-[:checked]:bg-white has-[:checked]:text-brand-700 has-[:checked]:shadow-sm"><input type="radio" name="cp_kind" value="<?= $k ?>" class="sr-only" <?= $k === $cpKind ? 'checked' : '' ?>><?= ui_icon($ic, 'w-4 h-4') ?><?= e($l) ?></label><?php endforeach; ?>
          </div><span id="cp-kind-note" class="text-[11px] text-amber-700"></span></div>
          <div class="cp-editor"><label class="block">
            <textarea data-ai="from_idea,img_prompt,improve,hashtags,cta,hook,shorten,tone_formal,tone_friendly,tone_excited,tone_funny,translate_en,translate_ar,variants,three,thread,review,score" name="content" id="content" rows="7" class="input" aria-label="<?= e(t('نص المنشور')) ?>" placeholder="<?= e(t('اكتب هنا...')) ?>"><?= e($old['content']) ?></textarea></label></div>
          <div class="flex flex-wrap items-center gap-1.5 mb-1"><button type="button" id="cp-bank-btn" class="inline-flex items-center gap-1.5 rounded-xl border border-brand-200 bg-brand-50 text-brand-700 px-3 py-1.5 text-sm font-medium hover:shadow-sm"><?= ui_icon('folder', 'w-4 h-4') ?><?= e(t('اسحب من المخزون')) ?></button>
            <?php $bkId = $posted ? (int)($_POST['bank_id'] ?? 0) : 0; $bkIt = $bkId > 0 && function_exists('cpl_item') ? cpl_item($bkId) : null; ?>
            <span id="cp-bank-tag" class="<?= $bkIt ? 'inline-flex' : 'hidden' ?> items-center gap-1.5 rounded-xl border border-ink-200 bg-ink-50 ps-3 pe-1 py-1 text-xs text-ink-600 max-w-full min-w-0"><span class="truncate max-w-[16rem]" dir="auto" title="<?= e(t('بعد الإرسال يخرج هذا المنشور من المخزون.')) ?>"><?= $bkIt ? e(t('من المخزون: %s', (string)($bkIt['topic']['title'] ?? '') ?: mb_substr((string)$bkIt['linkedin'], 0, 50))) : '' ?></span><input type="hidden" name="bank_id" value="<?= $bkIt ? $bkId : '' ?>"><button type="button" class="w-7 h-7 grid place-items-center rounded-lg hover:bg-ink-100" title="<?= e(t('إزالة الربط بالمخزون')) ?>" aria-label="<?= e(t('إزالة الربط بالمخزون')) ?>">×</button></span></div>
          <div class="flex flex-wrap items-center gap-1.5" id="cp-tools"><span class="cp-sec me-1"><?= e(t('أدوات')) ?></span>
          <?php if (module_enabled('crm') && can('crm.view')):
            $ctaW = crm_cta_words(); $tcfg = crm_track_cfg((int)ws('id')); $waN = preg_replace('/\D/', '', (string)$tcfg['wa']);
            $ctas = [];
            if ($ctaW) $ctas[] = ['k' => 'word', 'ic' => 'chat', 'l' => t('اكتب «%s» في الكومنت', $ctaW[0]), 'x' => t('👇 اكتب «%s» في الكومنتات وهنبعتلك التفاصيل', $ctaW[0]), 'lt' => t('اكتب «%s» في الكومنت'), 'xt' => t('👇 اكتب «%s» في الكومنتات وهنبعتلك التفاصيل')];
            if (setting('crm_book_on_' . (int)ws('id'), '0') === '1') $ctas[] = ['k' => 'book', 'ic' => 'calendar', 'l' => t('لينك حجز ميعاد'), 'x' => t('📅 احجز مكالمة: %s', crm_book_url())];
            if (setting('crm_form_on_' . (int)ws('id'), '1') === '1') $ctas[] = ['k' => 'form', 'ic' => 'file', 'l' => t('لينك الفورم'), 'x' => t('📝 سيب بياناتك وهنكلمك: %s', crm_form_url())];
            if ($waN !== '') $ctas[] = ['k' => 'wa', 'ic' => 'phone', 'l' => t('لينك واتساب'), 'x' => t('🟢 كلّمنا واتساب: %s', 'https://wa.me/' . $waN)];
          ?>
          <div class="relative" id="cp-cta-w"><button type="button" class="cp-tool" id="cp-cta-btn" aria-expanded="false"><?= ui_icon('megaphone', 'w-4 h-4') ?><?= e(t('دعوة للتواصل')) ?><svg class="w-3 h-3 opacity-60" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></svg></button>
          <div class="hidden absolute z-30 top-full mt-2 start-0 w-[min(20rem,calc(100vw-56px))] rounded-2xl border border-ink-200 bg-white p-3 shadow-2xl flex flex-col items-stretch gap-1.5" id="cp-cta"><span class="text-[11px] text-ink-500 mb-1"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3v8a6 6 0 0012 0V3h-4v8a2 2 0 01-4 0V3zM6 7h4M14 7h4"/></svg> <?= e(t('دعوة للتواصل (عشان المنشور يجيب عملاء):')) ?></span>
            <?php foreach ($ctas as $ct): ?><button type="button" class="chip text-xs" data-k="<?= e($ct['k']) ?>" data-cta="<?= e($ct['x']) ?>" title="<?= e($ct['x']) ?>"<?php if (isset($ct['xt'])): ?> data-xt="<?= e($ct['xt']) ?>" data-lt="<?= e($ct['lt']) ?>"<?php endif; ?>><?= ui_icon($ct['ic'], 'w-4 h-4') ?><span><?= e($ct['l']) ?></span></button>
              <?php if ($ct['k'] === 'word' && (is_ws_owner() || can('crm.manage'))): ?><div class="rounded-xl bg-ink-50 p-2.5 -mt-0.5 mb-1 space-y-2" data-mk-stop><label class="flex items-center gap-2 text-[11px] text-ink-600"><?= e(t('الكلمة اللي العميل يكتبها:')) ?><input id="cp-word" class="input !mt-0 !py-1 !h-8 text-sm flex-1" dir="auto" maxlength="30" value="<?= e($ctaW[0]) ?>"></label>
                <div class="flex flex-wrap gap-1"><?php foreach ([t('مهتم'), t('التفاصيل'), t('السعر'), t('احجز'), t('أرغب')] as $sg): ?><button type="button" class="rounded-full border border-ink-200 bg-white px-2 py-0.5 text-[11px] text-ink-700 hover:border-brand-400" data-wsg="<?= e($sg) ?>"><?= e($sg) ?></button><?php endforeach; ?></div>
                <p class="text-[10px] text-ink-400"><?= e(t('الكلمات اللي استخدمتها قبل كده بتفضل تتلقط في التعليقات.')) ?></p></div><?php endif; ?><?php endforeach; ?>
            <button type="button" class="text-start rounded-xl px-3 py-2 text-sm text-ink-800 hover:bg-brand-50" id="cp-track"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1"/></svg> <?= e(t('لينك متتبع')) ?></button>
            <?php if (count($ctas) < 2): ?><a class="link text-[11px]" href="<?= e(url('crm_capture')) ?>"><?= e(t('فعّل الحجز والفورم من الـ Leads ← أدوات')) ?></a><?php endif; ?>
          </div></div>
          <?php if ($ctaW && module_enabled('automations')):
            $link = setting('crm_book_on_' . (int)ws('id'), '0') === '1' ? crm_book_url() : (setting('crm_form_on_' . (int)ws('id'), '1') === '1' ? crm_form_url() : ''); ?>
          <div id="cp-auto" class="hidden basis-full w-full min-w-0 mt-1 rounded-xl border border-ink-200 bg-ink-50 p-3 space-y-2 text-sm whitespace-normal">
            <div class="font-medium text-ink-900"><?= e(t('رد أوتوماتيك على «%s»', $ctaW[0])) ?></div>
            <p class="text-[11px] text-ink-500"><?= e(t('أي حد يعلّق بالكلمة دي على أي منشور للحسابات المختارة: بيترد عليه رد عام، وبتوصله رسالة خاصة فيها اللينك (فيسبوك وإنستجرام)، وبيظهر في العملاء المقترحين.')) ?></p>
            <input id="cp-auto-reply" data-ai="auto_msg,polish_reply" class="input !py-1.5 text-sm w-full" maxlength="300" value="<?= e(t('بعتنالك رسالة خاصة فيها التفاصيل 📩')) ?>">
            <textarea id="cp-auto-dm" data-ai="auto_msg,improve" rows="3" class="input text-sm w-full whitespace-pre-wrap break-words" maxlength="900" dir="auto"><?= e(t('أهلاً! دي التفاصيل اللي طلبتها 👇') . ($link !== '' ? "\n" . $link : '')) ?></textarea>
            <div class="flex items-center gap-2"><button type="button" id="cp-auto-go" class="btn-primary !py-1.5 !text-xs"><?= e(t('فعّل على الحسابات المختارة')) ?></button><span id="cp-auto-msg" class="text-xs"></span></div>
          </div>
          <?php endif; ?>
          <script<?= csp_nz() ?>>(function () { var cb = document.getElementById('cp-cta-btn'), cp = document.getElementById('cp-cta'); if (cb) { cb.addEventListener('click', function (e) { e.stopPropagation(); var o = cp.classList.toggle('hidden'); cb.setAttribute('aria-expanded', o ? 'false' : 'true'); }); document.addEventListener('click', function (e) { if ((!cp.contains(e.target) && !e.target.closest('#cp-cta-btn')) || e.target.closest('[data-cta]')) { cp.classList.add('hidden'); cb.setAttribute('aria-expanded', 'false'); } }); cp.querySelectorAll('.chip').forEach(function (x) { x.className = 'text-start rounded-xl px-3 py-2 text-sm text-ink-800 hover:bg-brand-50'; }); } })();
          (function () { var wi = document.getElementById('cp-word'), wb = document.querySelector('#cp-cta [data-k="word"]'), ah = document.querySelector('#cp-auto .font-medium'); if (!wi || !wb) return;
            function paint(w) { wb.dataset.cta = wb.dataset.xt.replace('%s', w); wb.title = wb.dataset.cta; wb.querySelector('span').textContent = wb.dataset.lt.replace('%s', w); if (ah) ah.textContent = <?= json_encode(t('رد أوتوماتيك على «%s»'), JSON_UNESCAPED_UNICODE) ?>.replace('%s', w); }
            function save(w) { w = w.trim(); if (!w) return; var old = wb.dataset.cta, ta = document.getElementById('content'); paint(w); if (ta.value.indexOf(old) > -1) { ta.value = ta.value.replace(old, wb.dataset.cta); ta.dispatchEvent(new Event('input', { bubbles: true })); }
              var fd = new FormData(); fd.append('action', 'cta_word'); fd.append('word', w); fd.append('_csrf', <?= json_encode(csrf_token()) ?>); fetch(location.href, { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (r) { if (!r.ok && window.fxToast) fxToast(r.error, 'error'); else if (window.fxToast) fxToast(<?= json_encode(t('حُفظت الكلمة ✓'), JSON_UNESCAPED_UNICODE) ?>); }); }
            wi.addEventListener('change', function () { save(wi.value); }); wi.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); save(wi.value); } });
            document.getElementById('cp-cta').addEventListener('click', function (e) { var g = e.target.closest('[data-wsg]'); if (!g) return; e.stopPropagation(); wi.value = g.dataset.wsg; save(g.dataset.wsg); }); })();
          (function () { var b = document.getElementById('cp-cta'), ta = document.getElementById('content'); if (!b || !ta) return; b.addEventListener('click', function (e) { var x = e.target.closest('[data-cta]'); if (!x) return; var v = ta.value.replace(/\s+$/, ''); if (x.dataset.k === 'word') { var au = document.getElementById('cp-auto'); if (au) au.classList.remove('hidden'); } if (v.indexOf(x.dataset.cta) > -1) return; ta.value = (v ? v + '\n\n' : '') + x.dataset.cta; ta.dispatchEvent(new Event('input', { bubbles: true })); ta.focus(); });
            var tr = document.getElementById('cp-track'); if (tr) tr.addEventListener('click', function () {
              (window.cptAsk ? window.cptAsk({ title: <?= json_encode(t('الرابط اللي عاوز تتابعه (موقعك، صفحة منتج، فورم…):'), JSON_UNESCAPED_UNICODE) ?>, value: <?= json_encode((string)setting('crm_site_url_' . (int)ws('id'), '') ?: 'https://', JSON_UNESCAPED_UNICODE) ?>, ltr: true }) : Promise.resolve(null)).then(function (u) { if (!u) return;
              var fd = new FormData(); fd.append('action', 'track_link'); fd.append('url', u.trim()); fd.append('label', ta.value.split('\n')[0].slice(0, 120)); fd.append('_csrf', <?= json_encode(csrf_token()) ?>);
              fetch(location.href, { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (r) { if (!r.ok) return (window.fxToast ? fxToast(r.error, 'error') : alert(r.error)); var v = ta.value.replace(/\s+$/, ''); ta.value = (v ? v + '\n\n' : '') + '🔗 ' + r.short; ta.dispatchEvent(new Event('input', { bubbles: true })); }).catch(function () { window.fxToast && fxToast((window.T && T.liveFailed) || 'Error', 'error'); }); });
            });
            var go = document.getElementById('cp-auto-go'); if (go) go.addEventListener('click', function () {
              var accs = Array.prototype.map.call(document.querySelectorAll('input[name="accounts[]"]:checked'), function (c) { return c.value; }), m = document.getElementById('cp-auto-msg');
              if (!accs.length) { m.className = 'text-xs text-red-600'; m.textContent = <?= json_encode(t('اختر الحسابات أولًا.'), JSON_UNESCAPED_UNICODE) ?>; return; }
              var fd = new FormData(); fd.append('action', 'cta_auto'); fd.append('word', (document.getElementById('cp-word') || {}).value || <?= json_encode($ctaW[0] ?? '', JSON_UNESCAPED_UNICODE) ?>); fd.append('reply', document.getElementById('cp-auto-reply').value); fd.append('dm', document.getElementById('cp-auto-dm').value); accs.forEach(function (a) { fd.append('accounts[]', a); }); fd.append('_csrf', <?= json_encode(csrf_token()) ?>);
              go.disabled = true;
              fetch(location.href, { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (r) {
                go.disabled = false; if (!r.ok) { m.className = 'text-xs text-red-600'; m.textContent = r.error; return; }
                m.className = 'text-xs text-lime-700'; m.textContent = <?= json_encode(t('اتفعّل على %s حساب ✓'), JSON_UNESCAPED_UNICODE) ?>.replace('%s', r.made) + (r.had ? ' · ' + <?= json_encode(t('%s كان متفعّل قبل كده'), JSON_UNESCAPED_UNICODE) ?>.replace('%s', r.had) : '');
              }).catch(function () { go.disabled = false; });
            }); })();</script>
          <?php endif; ?>
          <div id="cpt-bar" class="contents">
            <button type="button" class="cp-tool" data-tool="tpl"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 8h11v12H8zM5 16V4h11"/></svg> <?= e(t('قوالب جاهزة')) ?></button>
            <button type="button" class="cp-tool" data-tool="tags"># <?= e(t('بنك الهاشتاجات')) ?></button>
            <button type="button" class="cp-tool" data-tool="link"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1"/></svg> <?= e(t('منشور من لينك')) ?></button>
            <button type="button" class="cp-tool" data-tool="brand" title="<?= e(t('لوجو وعلامة مائية وإطار بلون الشركة على الصور اللي رفعتها')) ?>"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21a9 9 0 110-18c5 0 9 3.6 9 8 0 2.5-2 4-4.5 4H15a2 2 0 00-1.4 3.4A1.5 1.5 0 0112 21zM7.5 11h.01M10 7.5h.01M14.5 7.5h.01M17 11h.01"/></svg> <?= e(t('هوية الصورة')) ?></button>
            <?php if (module_enabled('crm') && can('crm.view')): ?><button type="button" class="cp-tool" data-tool="coupon" data-q="<?= e(t('كود الخصم (سيبه فاضي ونعمله لك):')) ?>" data-line="<?= e(t('🎟 كود الخصم: %s')) ?>" title="<?= e(t('كود خصم مربوط بالمنشور. لما عميل يكتبه في كومنت أو رسالة بيتسجل عليه، وتشوف النتيجة في تقارير المبيعات')) ?>"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12V4h8l10 10-8 8zM7.5 8.5h.01"/></svg> <?= e(t('كوبون')) ?></button><?php endif; ?>
            <button type="button" class="cp-tool" data-tool="ab" title="<?= e(t('نسختين بنصين مختلفين، والتحليلات تقولك أنهي كسب')) ?>"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 3h6M10 3v6L4 19a1 1 0 001 2h14a1 1 0 001-2l-6-10V3M7 15h10"/></svg> A/B</button>
            <button type="button" class="cp-tool" data-tool="side"><?= ui_icon('layers', 'w-4 h-4 inline-block align-[-3px]') ?> <?= e(t('النص على كل حساب')) ?></button>
            <button type="button" class="cp-tool" data-tool="ver" title="<?= e(t('بيعمل نسخة مظبوطة لكل حساب مختار: طول X، الهاشتاجات، واللينكات في إنستجرام')) ?>"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9a3 3 0 100-6 3 3 0 000 6zM6 21a3 3 0 100-6 3 3 0 000 6zM20 4L8.1 15.9M14.5 14.5L20 20M8.1 8.1L12 12"/></svg> <?= e(t('نسخة لكل منصة')) ?></button>
          </div>
          </div>
          <div id="cpt-pane" class="hidden rounded-2xl border border-ink-200 bg-ink-50/60 p-3"></div>
          <div id="cpt-ab" class="<?= trim($old['ab'][0]) === '' ? 'hidden ' : '' ?>rounded-2xl border border-violet-200 bg-violet-50/40 p-3 space-y-2">
            <div class="text-sm font-semibold text-ink-900"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 3h6M10 3v6L4 19a1 1 0 001 2h14a1 1 0 001-2l-6-10V3M7 15h10"/></svg> <?= e(t('النسخة B')) ?></div>
            <textarea name="ab_text" data-ai="variants,hook,cta,improve,shorten,tone_friendly" rows="4" class="input text-sm" dir="auto" placeholder="<?= e(t('نفس الفكرة بصياغة أو افتتاحية أو دعوة مختلفة')) ?>"><?= e($old['ab'][0]) ?></textarea>
            <label class="flex items-center gap-2 text-xs text-ink-600"><?= e(t('تتنشر بعد النسخة A بـ')) ?> <input type="number" name="ab_gap" min="1" max="168" value="<?= (int)$old['ab'][1] ?>" class="input !mt-0 !py-1 !w-20 text-xs"> <?= e(t('ساعة')) ?></label>
            <p class="text-[11px] text-ink-500"><?= e(t('النتيجة (أنهي نسخة تفاعلها أعلى) بتظهر في التحليلات تحت "أفضل 10 منشورات". شغال مع الجدولة والنشر دلوقتي.')) ?></p>
          </div>
          <div id="cpt-check" class="flex flex-wrap gap-1.5 text-[11px]"></div>
          <div class="border-t border-ink-100 pt-4"><div class="flex flex-wrap items-center gap-x-2 gap-y-1 mb-2"><b class="text-ink-900 whitespace-nowrap"><?= e(t('صور أو فيديو')) ?></b><span class="text-[11px] text-ink-400"><?= e(t('اختياري')) ?> · <?= e(t('الصور بأي حجم (تُصغَّر تلقائيًا) · الفيديو حتى 1 جيجا · ملفات PDF للمنصات التي تقبلها')) ?></span><?php if (can('ai.use')): ?>
            <div class="relative ms-auto" id="mai"><button type="button" id="mai-btn" class="w-8 h-8 grid place-items-center rounded-lg border border-brand-200 bg-brand-50 text-brand-700 hover:shadow-sm" title="<?= e(t('الذكاء الاصطناعي')) ?>" aria-label="<?= e(t('الذكاء الاصطناعي')) ?>" aria-expanded="false"><?= ai_icon('spark', 'w-4 h-4') ?></button>
              <div id="mai-pop" class="hidden absolute end-0 z-40 mt-2 w-60 rounded-2xl border border-ink-200 bg-white p-1.5 shadow-2xl text-sm"></div></div>
            <?php endif; ?></div>
          <label class="block">
            <input type="file" name="media[]" id="mediaInput" multiple accept="image/*,video/*,application/pdf" class="input"></label>
          <div id="mediaPreview" class="flex flex-wrap gap-2 mt-3"></div>
          <div class="mt-3 flex flex-wrap items-center gap-1.5" id="cp-mtools"><button type="button" id="libPick" class="cp-tool"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6a1 1 0 011-1h5l2 2h9a1 1 0 011 1v10a1 1 0 01-1 1H4a1 1 0 01-1-1z"/></svg> <?= e(t('اختار من مكتبة الوسائط')) ?></button></div></div>
          <div id="libMedia" class="flex flex-wrap gap-2 mt-2"><?php foreach ($editMedia as $em): $isV = ($em['type'] ?? '') === 'video'; ?><div class="relative w-20 h-20 rounded-xl overflow-hidden border border-ink-200 bg-ink-100" data-keep><?php if ($isV): ?><video muted preload="metadata" class="w-full h-full object-cover" src="<?= e((string)$em['url']) ?>#t=0.5"></video><?php else: ?><img alt="" class="w-full h-full object-cover" src="<?= e((string)($em['thumbnail'] ?? $em['url'])) ?>"><?php endif; ?><input type="hidden" name="keep_media[]" value="<?= e(json_encode($em, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?>"><button type="button" data-ux="drop" class="absolute top-1 end-1 w-9 h-9 sm:w-6 sm:h-6 grid place-items-center rounded-full bg-ink-900/70 text-white text-xs" aria-label="<?= e(t('إزالة')) ?>">✕</button></div><?php endforeach; ?></div>
          <div id="cp-order" class="mt-3 hidden" role="group" aria-labelledby="cp-order-h"><p class="text-xs text-ink-600 mb-2"><b id="cp-order-h" class="text-ink-900"><?= e(t('ترتيب الظهور')) ?></b> · <?= e(t('الأول هو الغلاف. اسحب لتغيير الترتيب أو استخدم السهمين.')) ?></p><ol class="flex flex-wrap gap-2 list-none p-0 m-0"></ol><p class="sr-only" role="status" aria-live="polite"></p></div>
          <script<?= csp_nz() ?>>
          (function () {
            var box = document.getElementById('libMedia'), btn = document.getElementById('libPick'); if (!btn || !window.mediaPick) return;
            var form = btn.closest('form');
            function add(f) {
              if (form.querySelector('input[name="lib_media[]"][value="' + f.id + '"]')) return;
              var w = document.createElement('div'); w.className = 'relative w-20 h-20 rounded-xl overflow-hidden border border-ink-200 bg-ink-100';
              w.innerHTML = (f.kind === 'video' ? '<video muted preload="metadata" class="w-full h-full object-cover"></video>' : '<img alt="" class="w-full h-full object-cover">') + '<input type="hidden" name="lib_media[]"><button type="button" class="absolute top-1 end-1 w-9 h-9 sm:w-6 sm:h-6 grid place-items-center rounded-full bg-ink-900/70 text-white text-xs" aria-label="<?= e(t('إزالة')) ?>">×</button>';
              w.querySelector('img, video').src = f.kind === 'video' ? f.url + '#t=0.5' : f.thumb || f.url; w.querySelector('input').value = f.id; w.title = f.name; if (f.bank) w.dataset.bank = '1';
              if (f.alt && f.kind !== 'video') { var al = document.createElement('input'); al.type = 'hidden'; al.name = 'lib_alt[' + f.id + ']'; al.value = f.alt; w.appendChild(al); w.dataset.alt = f.alt; }
              w.querySelector('button').onclick = function () { w.remove(); }; box.appendChild(w);
            }
            btn.onclick = function () { window.mediaPick({ accept: 'image,video', multiple: true, public: false }).then(function (fs) { (fs || []).forEach(add); }); };
            window.cpAddLib = add;
            // جاي من المصمم أو المكتبة (?lib=ID): الصورة بتتضاف للمنشور على طول
            <?php $pre = []; foreach (array_slice(array_filter(array_map('intval', explode(',', (string)($_GET['lib'] ?? '')))), 0, 10) as $lid) { $mr = media_get((int)ws('id'), $lid); if ($mr && empty($mr['deleted_at'])) { $mr = media_row($mr); $pre[] = ['id' => $mr['id'], 'url' => $mr['url'], 'thumb' => $mr['thumb'], 'kind' => $mr['kind'], 'name' => $mr['name']]; } } ?>
            <?= json_encode($pre, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>.forEach(add);
          })();
          </script>
          <?php if (can('ai.use') && function_exists('img_provider') && img_provider() !== ''): ?>
          <button type="button" id="pst-open" class="hidden items-center gap-1.5 rounded-xl bg-gradient-to-l from-brand-600 to-fuchsia-600 px-3.5 py-2 text-sm font-semibold text-[#fff] shadow-sm hover:shadow-md"><?= ai_icon('spark', 'w-4 h-4') ?> <?= e(t('صمّم صورة من المنشور')) ?></button>
          <dialog id="pst" class="m-auto w-[min(760px,94vw)] rounded-3xl p-0 shadow-2xl backdrop:bg-ink-900/50">
            <div class="flex items-center gap-3 border-b border-ink-100 px-5 py-3.5">
              <b class="text-ink-900"><?= e(t('تصميم صورة من المنشور')) ?></b>
              <ol class="flex items-center gap-2 text-xs text-ink-500 ms-auto"><li data-stp="1" class="font-bold text-brand-700">1 · <?= e(t('الإعداد')) ?></li><li>›</li><li data-stp="2">2 · <?= e(t('التصميم')) ?></li></ol>
              <button type="button" data-pst-x class="w-8 h-8 grid place-items-center rounded-full hover:bg-ink-100 text-ink-500" aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-4 h-4') ?></button>
            </div>
            <div id="pst-1" class="p-5 space-y-4 max-h-[75vh] overflow-y-auto">
              <div class="grid sm:grid-cols-3 gap-3">
                <div><label class="label"><?= e(t('المقاس')) ?></label><select id="pst-aspect" class="input">
                  <option value="1:1"><?= e(t('منشور مربع 1:1')) ?></option><option value="4:5"><?= e(t('منشور طولي 4:5')) ?></option><option value="9:16"><?= e(t('ستوري / ريلز 9:16')) ?></option><option value="16:9"><?= e(t('عرضي 16:9 (لينكدإن، إكس، يوتيوب)')) ?></option></select></div>
                <div><label class="label"><?= e(t('الأسلوب')) ?></label><select id="pst-style" class="input">
                  <?php $vsK = (array)(kb_get((int)ws('id'))['visual_style'] ?? []); $lgPalK = function_exists('kb_logo_palette') ? kb_logo_palette((int)ws('id')) : []; $hasBrand = $lgPalK || trim((string)($vsK['colors'] ?? '') . ($vsK['style'] ?? '')) !== ''; if ($hasBrand): ?><option value="brand" selected><?= e(t('هوية الشركة')) ?></option><?php endif; ?>
                  <option value="photo"><?= e(t('تصوير احترافي')) ?></option><option value="corporate"><?= e(t('شركات B2B')) ?></option><option value="minimal"><?= e(t('بسيط مسطّح')) ?></option><option value="3d"><?= e(t('ثلاثي الأبعاد')) ?></option><option value="illustration"><?= e(t('رسم توضيحي')) ?></option><option value="luxury"><?= e(t('فاخر')) ?></option></select></div>
<?php if (img_provider() === 'openai'): ?>                <div><label class="label"><?= e(t('الجودة')) ?></label><select id="pst-q" class="input"><option value="low"><?= e(t('سريعة (أرخص)')) ?></option><option value="medium" selected><?= e(t('متوسطة')) ?></option><option value="high"><?= e(t('عالية (أغلى)')) ?></option></select></div><?php else: ?><div><label class="label"><?= e(t('الموديل')) ?></label><p class="input !bg-ink-50 text-xs truncate" dir="ltr"><?= e(img_or_conn() ? img_or_model(img_or_conn()) : '') ?></p></div><?php endif; ?>
              </div>
              <?php if ($hasBrand): preg_match_all('/#[0-9a-f]{6}\b|#[0-9a-f]{3}\b/i', (string)($vsK['colors'] ?? ''), $hx); if ($lgPalK) $hx[0] = $lgPalK; ?>
              <div class="flex flex-wrap items-center gap-2 rounded-xl bg-ink-50 px-3 py-2 text-xs text-ink-700"><b><?= e(t('تُطبَّق هوية الشركة:')) ?></b>
                <?php foreach (array_slice(array_values(array_unique(array_map('strtoupper', $hx[0]))), 0, 6) as $c): ?><span class="w-5 h-5 rounded-full border-2 border-ink-300 shadow-sm" style="background:<?= e($c) ?>" title="<?= e($c) ?>"></span><?php endforeach; ?>
                <span class="truncate max-w-[40ch]"><?= e($lgPalK ? t('ألوان الشعار') . (trim((string)($vsK['style'] ?? '')) !== '' ? ' · ' . mb_substr((string)$vsK['style'], 0, 60) : '') : mb_substr(utrim((string)($vsK['colors'] ?? '') . ' · ' . ($vsK['style'] ?? ''), ' ·'), 0, 90)) ?></span>
                <a href="<?= e(url('knowledge')) ?>#visual_style" target="_blank" class="link ms-auto"><?= e(t('تعديل')) ?></a></div>
              <?php else: ?>
              <p class="rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-800"><?= e(t('لا توجد هوية بصرية في قاعدة المعرفة، فالتصميم لن يلتزم بألوانك.')) ?> <a href="<?= e(url('knowledge')) ?>#visual_style" target="_blank" class="link"><?= e(t('أضف الألوان والأسلوب')) ?></a></p>
              <?php endif; ?>
              <?php $lgK = function_exists('kb_logo') ? kb_logo((int)ws('id')) : null; if ($lgK && !in_array((string)$lgK['mime'], ['image/png', 'image/jpeg', 'image/webp'], true)) $lgK = null; if ($lgK): $lgR = media_row($lgK); ?>
              <label class="flex items-center gap-3 rounded-xl border border-ink-200 px-3 py-2 text-sm cursor-pointer"><input type="checkbox" id="pst-logo" checked><img src="<?= e($lgR['thumb'] ?: $lgR['url']) ?>" alt="" class="w-8 h-8 rounded object-contain bg-ink-50"><span><?= e(t('أرفق شعار الشركة في التصميم')) ?></span></label>
              <?php else: ?>
              <p class="text-xs text-ink-500"><?= e(t('لا يوجد شعار في قاعدة المعرفة.')) ?> <a href="<?= e(url('knowledge')) ?>#company" target="_blank" class="link"><?= e(t('أضف الشعار')) ?></a></p>
              <?php endif; ?>
              <div><label class="label"><?= e(t('عنوان مكتوب على الصورة (اختياري)')) ?></label><input id="pst-head" class="input" maxlength="80" placeholder="<?= e(t('اتركه فارغًا لصورة بدون كتابة')) ?>">
                <p class="text-[11px] text-amber-700 mt-1"><?= e(t('الكتابة الإنجليزية تخرج أدق. العربية قد تخرج بأخطاء في الحروف، راجعها قبل النشر.')) ?></p></div>
              <div><div class="flex items-center justify-between"><label class="label"><?= e(t('صور مرفقة (منتج، لوجو، شخص)')) ?></label><button type="button" id="pst-addref" class="link text-xs">+ <?= e(t('اختر أو ارفع من المكتبة')) ?></button></div>
                <div id="pst-refs" class="flex flex-wrap gap-2 min-h-[1rem]"></div><p class="text-[11px] text-ink-500 mt-1"><?= e(t('حتى 4 صور. الذكاء الاصطناعي يبني التصميم عليها.')) ?></p></div>
              <div><div class="flex items-center justify-between"><label class="label"><?= e(t('وصف الصورة (Prompt) بالإنجليزية')) ?></label><button type="button" id="pst-suggest" class="w-8 h-8 grid place-items-center rounded-lg border border-brand-200 bg-brand-50 text-brand-700 hover:shadow-sm disabled:opacity-50 disabled:animate-pulse" title="<?= e(t('اكتب الوصف بالذكاء الاصطناعي')) ?>" aria-label="<?= e(t('اكتب الوصف بالذكاء الاصطناعي')) ?>"><?= ai_icon('spark', 'w-4 h-4') ?></button></div>
                <textarea id="pst-prompt" rows="6" maxlength="4000" class="input font-mono text-xs" dir="ltr" placeholder="<?= e(t('اكتب فكرتك للصورة بأي لغة، ثم اضغط النجمة لتحويلها لوصف احترافي. أو اضغط النجمة مباشرة ليكتبه من نص المنشور.')) ?>"></textarea></div>
              <p id="pst-err1" class="text-xs text-red-600 hidden"></p>
              <div class="sticky bottom-0 -mx-5 -mb-5 flex justify-end gap-2 border-t border-ink-100 bg-white px-5 py-3"><button type="button" data-pst-x class="btn-ghost"><?= e(t('إلغاء')) ?></button><button type="button" id="pst-next" class="btn-primary"><?= e(t('التالي: صمّم')) ?></button></div>
            </div>
            <div id="pst-2" class="hidden p-5 space-y-4">
              <div class="grid place-items-center rounded-2xl bg-ink-50 min-h-[320px] overflow-hidden" id="pst-stage"></div>
              <p id="pst-err2" class="text-xs text-red-600 hidden"></p>
              <div class="flex flex-wrap items-center gap-2"><span id="pst-saved" class="text-xs text-lime-700 hidden">✓ <?= e(t('حُفظت في مكتبة الوسائط')) ?></span>
                <button type="button" id="pst-back" class="btn-ghost ms-auto"><?= e(t('تعديل الإعداد')) ?></button>
                <button type="button" id="pst-again" class="btn-ghost"><?= e(t('إعادة التصميم')) ?></button>
                <button type="button" id="pst-use" class="btn-primary" disabled><?= e(t('أضفها للمنشور')) ?></button>
                <button type="button" data-pst-x class="btn-ghost"><?= e(t('خروج')) ?></button></div>
            </div>
          </dialog>
          <script<?= csp_nz() ?>>
          (function () {
            var dlg = document.getElementById('pst'); if (!dlg || dlg.dataset.on) return; dlg.dataset.on = 1;
            var $ = function (id) { return document.getElementById(id); }, refs = [], file = null, busy = false, csrf = document.querySelector('meta[name=csrf-token]').content;
            var L = <?= json_encode(['wait' => t('جاري التصميم... قد يستغرق حتى دقيقة'), 'writing' => t('يكتب الوصف...'), 'noText' => t('اكتب نص المنشور أولًا، الصورة تتصمم بناءً عليه.'), 'added' => t('أُضيفت للمنشور ✓'), 'err' => t('حدث خطأ، حاول مرة أخرى.'), 'remove' => t('حذف'), 'noPrompt' => t('اكتب وصف الصورة.')], JSON_UNESCAPED_UNICODE) ?>;
            function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
            function post(d) { var fd = new FormData(); Object.keys(d).forEach(function (k) { [].concat(d[k]).forEach(function (v) { fd.append(k, v); }); }); fd.append('_csrf', csrf);
              return fetch(location.pathname + '?p=compose', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf } }).then(function (r) { return r.text(); }).then(function (t) { try { return JSON.parse(t); } catch (e) { return { ok: false, error: L.err + ' (' + t.replace(/<[^>]+>/g, ' ').trim().slice(0, 120) + ')' }; } }); }
            function step(n) { $('pst-1').classList.toggle('hidden', n !== 1); $('pst-2').classList.toggle('hidden', n !== 2); dlg.querySelectorAll('[data-stp]').forEach(function (li) { li.classList.toggle('font-bold', +li.dataset.stp === n); li.classList.toggle('text-brand-700', +li.dataset.stp === n); }); }
            function err(id, m) { var e = $(id); e.textContent = m || ''; e.classList.toggle('hidden', !m); }
            function txt() { var c = document.getElementById('content'); return c ? c.value.trim() : ''; }
            function suggest() { if (!txt() && !$('pst-prompt').value.trim()) { err('pst-err1', L.noText); return; } err('pst-err1', ''); var pr = $('pst-prompt'), b = $('pst-suggest'); b.disabled = true; pr.readOnly = true;
              post({ action: 'poster_prompt', idea: pr.value.trim(), text: txt(), aspect: $('pst-aspect').value, style: $('pst-style').value, headline: $('pst-head').value, nref: refs.length, use_logo: $('pst-logo') && $('pst-logo').checked ? 1 : '' }).then(function (d) { if (d.ok) pr.value = d.prompt; else err('pst-err1', d.error); }).finally(function () { b.disabled = false; pr.readOnly = false; }); }
            function paintRefs() { $('pst-refs').innerHTML = refs.map(function (f, i) { return '<span class="relative w-16 h-16 rounded-xl overflow-hidden border border-ink-200"><img src="' + esc(f.thumb || f.url) + '" class="w-full h-full object-cover" alt=""><button type="button" data-rm="' + i + '" class="absolute top-0.5 end-0.5 w-9 h-9 sm:w-6 sm:h-6 grid place-items-center rounded-full bg-ink-900/70 text-[#fff] text-xs" aria-label="' + esc(L.remove) + '">×</button></span>'; }).join(''); }
            function design() { if (busy) return; if ($('pst-prompt').value.trim().length < 10) { err('pst-err1', L.noPrompt); step(1); return; } busy = true; step(2); err('pst-err2', ''); file = null; $('pst-use').disabled = true; $('pst-saved').classList.add('hidden'); $('pst-again').disabled = true;
              $('pst-stage').innerHTML = '<div class="text-center p-8"><div class="mx-auto mb-3 w-10 h-10 rounded-full border-4 border-brand-200 border-t-brand-600 animate-spin"></div><p class="text-sm text-ink-600">' + L.wait + '</p></div>';
              post({ action: 'poster_gen', prompt: $('pst-prompt').value, aspect: $('pst-aspect').value, style: $('pst-style').value, quality: $('pst-q') ? $('pst-q').value : '', use_logo: $('pst-logo') && $('pst-logo').checked ? 1 : '', 'refs[]': refs.map(function (f) { return f.id; }) }).then(function (d) {
                if (!d.ok) { $('pst-stage').innerHTML = ''; err('pst-err2', d.error); return; } file = d.file;
                $('pst-stage').innerHTML = '<img src="' + d.file.url + '" alt="" class="max-h-[60vh] w-auto object-contain">'; $('pst-use').disabled = false; $('pst-saved').classList.remove('hidden');
              }).catch(function () { $('pst-stage').innerHTML = ''; err('pst-err2', L.err); }).finally(function () { busy = false; $('pst-again').disabled = false; }); }
            $('pst-open').addEventListener('click', function () { step(1); dlg.showModal(); });
            dlg.addEventListener('click', function (e) { if (e.target.closest('[data-pst-x]')) dlg.close(); var rm = e.target.closest('[data-rm]'); if (rm) { refs.splice(+rm.dataset.rm, 1); paintRefs(); } });
            $('pst-suggest').onclick = suggest; $('pst-next').onclick = design; $('pst-again').onclick = design; $('pst-back').onclick = function () { step(1); };
            $('pst-prompt').addEventListener('input', function () { this.dataset.touched = '1'; });
            $('pst-addref').onclick = function () { if (!window.mediaPick) return; window.mediaPick({ accept: 'image', multiple: true, public: false }).then(function (fs) { (fs || []).forEach(function (f) { if (refs.length < 4 && !refs.some(function (x) { return x.id === f.id; })) refs.push(f); }); paintRefs(); }); };
            $('pst-use').onclick = function () { if (!file || !window.cpAddLib) return; window.cpAddLib(file); this.textContent = L.added; this.disabled = true; setTimeout(function () { dlg.close(); }, 600); };
            dlg.addEventListener('close', function () { $('pst-use').textContent = <?= json_encode(t('أضفها للمنشور'), JSON_UNESCAPED_UNICODE) ?>; });
          })();
          </script>
          <?php endif; ?>
          <script<?= csp_nz() ?>>
          (function () {
            var btn = document.getElementById('mai-btn'), pop = document.getElementById('mai-pop'); if (!btn) return;
            function firstImage() { var f = [].slice.call((document.getElementById('mediaInput') || {}).files || []).filter(function (x) { return /^image\//.test(x.type); })[0]; if (f) return f;
              var im = document.querySelector('#libMedia img'), id = document.querySelector('#libMedia input[name="lib_media[]"]'); return im ? (im.dataset.full || im.src) : null; }
            function items() { var out = [], img = firstImage();
              out.push(['pst', <?= json_encode(t('صمّم صورة من المنشور'), JSON_UNESCAPED_UNICODE) ?>]);
              if (img) document.querySelectorAll('#vis-box [data-vis]').forEach(function (b) { out.push(['vis:' + b.dataset.vis, b.textContent.trim()]); });
              if (!img && document.querySelector('#vis-box [data-vis]')) out.push(['note', <?= json_encode(t('اختر صورة لتظهر أوامر: اكتب منشورًا من الصورة، ووصف Alt.'), JSON_UNESCAPED_UNICODE) ?>]);
              return out; }
            function close() { pop.classList.add('hidden'); btn.setAttribute('aria-expanded', 'false'); }
            btn.addEventListener('click', function (e) { e.stopPropagation(); if (!pop.classList.contains('hidden')) return close();
              pop.innerHTML = items().map(function (x) { return x[0] === 'note' ? '<p class="px-3 py-2 text-[11px] text-ink-500 border-t border-ink-100 mt-1"><span></span></p>' : '<button type="button" data-mai="' + x[0] + '" class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-start hover:bg-ink-50">✦ <span></span></button>'; }).join('');
              items().forEach(function (x, i) { pop.children[i].querySelector('span').textContent = x[1]; });
              pop.classList.remove('hidden'); btn.setAttribute('aria-expanded', 'true'); });
            pop.addEventListener('click', function (e) { var b = e.target.closest('[data-mai]'); if (!b) return; close(); var k = b.dataset.mai;
              if (k === 'pst') { var po = document.getElementById('pst-open'); if (po) po.click(); else if (!<?= can('integrations.manage') ? 'true' : 'false' ?>) (window.fxToast || alert)(<?= json_encode(t('تصميم الصور يحتاج ربط OpenRouter أو OpenAI. اطلب ذلك من صاحب الشركة.'), JSON_UNESCAPED_UNICODE) ?>); else if ((window.fxRe ? fxRe : confirm)(<?= json_encode(t('تصميم الصور يحتاج ربط OpenRouter أو OpenAI من صفحة التكاملات. تفتحها الآن؟'), JSON_UNESCAPED_UNICODE) ?>)) location.href = <?= json_encode(url('connectors'), JSON_UNESCAPED_SLASHES) ?>; } else { var v = document.querySelector('#vis-box [data-vis="' + k.slice(4) + '"]'); if (v) v.click(); } });
            document.addEventListener('click', function (e) { if (!e.target.closest('#mai')) close(); });
            window.cpFirstImage = firstImage;
          })();
          </script>
          <?php if (ai_connection() && can('ai.use') && ai_feature_on('vision')): ?>
          <div class="hidden" id="vis-box">
            <?php foreach (['from_image', 'alt_text'] as $vk): if (!ai_feature_on($vk)) continue; ?>
              <button type="button" data-vis="<?= $vk ?>" class="cp-tool !border-brand-200 !bg-brand-50 !text-brand-700 disabled:opacity-60"><?= ai_icon('spark', 'w-3.5 h-3.5') ?> <?= e(ai_presets()[$vk]['label']) ?></button>
            <?php endforeach; ?>
            <span class="text-[11px] text-ink-400"><?= e(t('يستخدم أول صورة مختارة. يحتاج موديلًا يدعم الصور.')) ?></span>
          </div>
          <script<?= csp_nz() ?>>
          (function () {
            var box = document.getElementById('vis-box'); if (!box) return;
            function shrink(file) {
              return new Promise(function (ok, bad) {
                var img = new Image(), url = URL.createObjectURL(file);
                img.onload = function () { var k = Math.min(1, 1024 / Math.max(img.width, img.height)), c = document.createElement('canvas'); c.width = Math.round(img.width * k); c.height = Math.round(img.height * k); c.getContext('2d').drawImage(img, 0, 0, c.width, c.height); URL.revokeObjectURL(url); ok(c.toDataURL('image/jpeg', 0.85)); };
                img.onerror = bad; img.src = url;
              });
            }
            box.addEventListener('click', function (e) {
              var b = e.target.closest('[data-vis]'); if (!b) return;
              var f = window.cpFirstImage ? window.cpFirstImage() : [].slice.call(document.getElementById('mediaInput').files || []).filter(function (x) { return /^image\//.test(x.type); })[0];
              if (!f) { (window.aiToast || alert)(<?= json_encode(t('اختر صورة أولًا (أقل من 2 ميجا).'), JSON_UNESCAPED_UNICODE) ?>); return; }
              b.disabled = true; b.classList.add('animate-pulse');
              (typeof f === 'string' ? fetch(f, { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw new Error('lib'); return r.blob(); }) : Promise.resolve(f)).then(shrink).then(function (data) {
                var fd = new FormData(), c = document.getElementById('content'); fd.append('task', 'preset'); fd.append('preset', b.dataset.vis); fd.append('text', c.value); fd.append('image', data);
                return fetch('index.php?p=ai_task', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': document.querySelector('meta[name=csrf-token]').content } }).then(function (r) { return r.json(); }).then(function (d) {
                  if (d.error) { (window.aiToast || alert)(d.error); return; }
                  if (d.mode === 'show') { var p = document.getElementById('vis-out') || document.createElement('div'); p.id = 'vis-out'; p.className = 'mt-2 w-full whitespace-pre-wrap rounded-xl border border-brand-200 bg-brand-50/60 p-3 text-sm'; p.textContent = d.text; (document.querySelector('.cp-dz') || box).after(p); }
                  else { c.value = d.text; c.dispatchEvent(new Event('input', { bubbles: true })); c.focus(); }
                });
              }).catch(function (er) { (window.aiToast || alert)(er && er.message === 'lib' ? <?= json_encode(t('تعذّر تحميل الصورة من المكتبة.'), JSON_UNESCAPED_UNICODE) ?> : ((window.T && T.liveFailed) || 'Error')); }).finally(function () { b.disabled = false; b.classList.remove('animate-pulse'); });
            });
          })();
          </script>
          <?php endif; ?>
          <?php if (connector('higgsfield') && ai_feature_on('image')): ?>
          <div class="mt-4 rounded-2xl border border-dashed border-ink-300 p-4" id="hf-box">
            <div class="flex items-center gap-2 mb-2"><span class="w-6 h-6 rounded-lg bg-[#0B0F0D] text-[#fff] text-xs font-semibold flex items-center justify-center">H</span><b class="text-sm text-ink-900"><?= e(t('توليد صورة بالذكاء الاصطناعي')) ?></b></div>
            <div class="flex flex-wrap items-center gap-2 mb-2 text-xs">
<?php if (ai_feature_on('video')): ?><select id="hf-kind" class="input !mt-0 !w-auto !py-1.5 text-xs"><option value="image"><?= e(t('صورة')) ?></option><option value="video"><?= e(t('فيديو (أغلى)')) ?></option></select><?php endif; ?>
              <select id="hf-aspect" class="input !mt-0 !w-auto !py-1.5 text-xs"><option value=""><?= e(t('المقاس الافتراضي')) ?></option><option value="1:1"><?= e(t('مربع 1:1')) ?></option><option value="4:5"><?= e(t('منشور 4:5')) ?></option><option value="9:16"><?= e(t('ستوري 9:16')) ?></option><option value="16:9"><?= e(t('عرضي 16:9')) ?></option></select>
              <label class="inline-flex items-center gap-1.5 text-ink-600 cursor-pointer"><input type="checkbox" id="hf-two" class="w-3.5 h-3.5"> <?= e(t('نسختين')) ?></label>
              <button type="button" id="hf-from-text" class="ms-auto link"><?= e(t('اكتب الوصف من نص المنشور')) ?></button>
            </div>
            <div class="flex gap-2 items-start">
              <textarea id="hf-prompt" data-ai="img_prompt,improve" rows="2" class="input !mt-0 flex-1 text-sm" placeholder="<?= e(t('صف الصورة: مثلاً كوب قهوة على طاولة خشب بإضاءة صباحية...')) ?>"></textarea>
              <button type="button" id="hf-go" class="btn-primary shrink-0"><?= e(t('توليد')) ?></button>
            </div>
            <p id="hf-status" class="text-xs text-ink-500 mt-2 hidden"></p>
            <div id="hf-results" class="grid grid-cols-3 sm:grid-cols-6 gap-2 mt-3">
              <?php foreach (hf_lib_list((int)ws('id'), 12) as $n): $isV = substr($n, -4) === '.mp4'; ?><div class="relative group"><button type="button" class="hf-img relative w-full rounded-xl overflow-hidden border-2 border-transparent hover:border-brand-400 transition aspect-square bg-ink-100" data-name="<?= e($n) ?>"><?php if ($isV): ?><video muted preload="metadata" class="w-full h-full object-cover" src="<?= e(url('ai_task', ['img' => $n])) ?>"></video><span class="absolute bottom-1 start-1 text-[10px] bg-black/70 text-[#fff] rounded px-1"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4l13 8-13 8z"/></svg></span><?php else: ?><img loading="lazy" class="w-full h-full object-cover" src="<?= e(url('ai_task', ['img' => $n])) ?>" alt=""><?php endif; ?><span class="absolute top-1.5 end-1.5 hidden w-6 h-6 rounded-full bg-brand-600 text-[#fff] text-xs items-center justify-center">✓</span></button><?php if (!$isV && ai_feature_on('video') && filemtime(hf_lib_dir((int)ws('id')) . '/' . $n) > time() - 6.5 * 86400): ?><button type="button" class="hf-tovideo absolute bottom-1 end-1 hidden group-hover:flex rounded-lg bg-black/70 text-[#fff] text-[10px] px-1.5 py-0.5" data-src="<?= e($n) ?>" title="<?= e(t('تحويل لفيديو')) ?>"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M4 6h11v12H4zM15 10l5-3v10l-5-3"/></svg></button><?php endif; ?></div><?php endforeach; ?>
            </div>
            <p class="text-[11px] text-ink-400 mt-2"><?= e(t('اضغط على الصورة لإضافتها للمنشور. التوليد يستهلك من رصيد Higgsfield.')) ?></p>
          </div>
          <script<?= csp_nz() ?>>
          (function () {
            var go = document.getElementById('hf-go'), pr = document.getElementById('hf-prompt'), st = document.getElementById('hf-status'), res = document.getElementById('hf-results'), form = go.closest('form');
            var csrf = document.querySelector('meta[name=csrf-token]').content, label = go.textContent, pending = 0;
            function call(data) { var fd = new FormData(); for (var k in data) fd.append(k, data[k]); return fetch('index.php?p=ai_task', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf } }).then(function (r) { return r.json(); }); }
            function msg(t, err) { st.textContent = t; st.classList.remove('hidden'); st.classList.toggle('text-red-600', !!err); }
            function done() { if (--pending <= 0) { pending = 0; go.disabled = false; go.textContent = label; } }
            function toggle(b) {
              var on = !b.dataset.on; b.dataset.on = on ? '1' : ''; var n = b.dataset.name;
              b.classList.toggle('border-brand-600', on); b.lastChild.classList.toggle('hidden', !on); b.lastChild.classList.toggle('flex', on);
              var inp = form.querySelector('input[name="ai_media[]"][value="' + CSS.escape(n) + '"]');
              if (on && !inp) { inp = document.createElement('input'); inp.type = 'hidden'; inp.name = 'ai_media[]'; inp.value = n; form.appendChild(inp); }
              if (!on && inp) inp.remove();
            }
            res.addEventListener('click', function (e) {
              var v = e.target.closest('.hf-tovideo');
              if (v) { if (!pr.value.trim()) { pr.placeholder = <?= json_encode(t('صف الحركة: مثلاً الكاميرا تقترب ببطء والبخار يتصاعد'), JSON_UNESCAPED_UNICODE) ?>; pr.focus(); return; } start({ task: 'image', kind: 'video', text: pr.value, src: v.dataset.src }); return; }
              var b = e.target.closest('.hf-img'); if (b) toggle(b);
            });
            function add(img) {
              var b = document.createElement('button'); b.type = 'button'; b.dataset.name = img.name;
              b.className = 'hf-img relative rounded-xl overflow-hidden border-2 border-transparent hover:border-brand-400 transition aspect-square bg-ink-100';
              b.innerHTML = (img.video ? '<video muted preload="metadata" class="w-full h-full object-cover"></video>' : '<img class="w-full h-full object-cover" alt="">') + '<span class="absolute top-1.5 end-1.5 hidden w-6 h-6 rounded-full bg-brand-600 text-[#fff] text-xs items-center justify-center">✓</span>';
              b.firstChild.src = img.src; res.prepend(b); toggle(b);
            }
            function poll(id, tries) {
              call({ task: 'image_status', id: id }).then(function (s) {
                if (s.error) { msg(s.error, true); done(); return; }
                if (s.status === 'completed') { (s.images || []).forEach(add); if (pending <= 1) st.classList.add('hidden'); done(); return; }
                if (tries > 60) { msg(<?= json_encode(t('التوليد أخذ وقتًا أطول من المعتاد. جرّب مرة أخرى.'), JSON_UNESCAPED_UNICODE) ?>, true); done(); return; }
                setTimeout(function () { poll(id, tries + 1); }, 3000);
              }).catch(function () { setTimeout(function () { poll(id, tries + 1); }, 5000); });
            }
            go.addEventListener('click', function () {
              if (!pr.value.trim()) { pr.focus(); return; }
              go.disabled = true; go.textContent = (window.T && T.working) || '...'; msg(<?= json_encode(t('جاري التوليد... غالبًا يأخذ من 10 إلى 60 ثانية.'), JSON_UNESCAPED_UNICODE) ?>);
              var kind = document.getElementById('hf-kind');
              start({ task: 'image', kind: kind ? kind.value : 'image', text: pr.value, aspect: document.getElementById('hf-aspect').value, count: document.getElementById('hf-two').checked ? 2 : 1 });
            });
            function start(data) {
              go.disabled = true; go.textContent = (window.T && T.working) || '...'; msg(data.kind === 'video' ? <?= json_encode(t('جاري توليد الفيديو... قد يأخذ عدة دقائق.'), JSON_UNESCAPED_UNICODE) ?> : <?= json_encode(t('جاري التوليد... غالبًا يأخذ من 10 إلى 60 ثانية.'), JSON_UNESCAPED_UNICODE) ?>);
              call(data).then(function (d) {
                if (d.error) { msg(d.error, true); go.disabled = false; go.textContent = label; return; }
                var ids = d.ids || [d.id]; pending = ids.length; ids.forEach(function (id) { poll(id, data.kind === 'video' ? -140 : 0); });
              }).catch(function () { msg((window.T && T.liveFailed) || 'Error', true); go.disabled = false; go.textContent = label; });
            }
            document.getElementById('hf-from-text').addEventListener('click', function () {
              var c = document.getElementById('content'); if (!c || !c.value.trim()) { c && c.focus(); return; }
              var b = this; b.classList.add('animate-pulse');
              call({ task: 'preset', preset: 'img_prompt', text: c.value }).then(function (d) { if (d.error) msg(d.error, true); else { pr.value = d.text; pr.focus(); } }).finally(function () { b.classList.remove('animate-pulse'); });
            });
          })();
          </script>
          <?php endif; ?>
                  </div>

        <div class="space-y-4" id="platformPanels">
          <p class="hidden cp-nop" id="noPanels"><?= e(t('اختر الحسابات التي ستنشر عليها، ويمكنك تخصيص النص والإعدادات لكل حساب هنا.')) ?></p>
          <?php foreach ($accounts as $a): $id = $a['_id']; $p = $a['platform']; $n = 'opt[' . $id . ']'; ?>
            <details class="card hidden panel group" data-acc="<?= e($id) ?>" <?= ($o($id, 'custom') !== '' || $o($id, 'first_comment') !== '' || $o($id, 'title') !== '') ? 'open' : '' ?>>
              <summary class="flex items-center gap-2 p-4 cursor-pointer select-none">
                <?= avatar(acc_pic($a), $a['displayName'] ?? '', 'w-7 h-7') ?>
                <b class="text-sm"><?= e($a['displayName'] ?? $a['username'] ?? '') ?></b>
                <span class="badge"><?= e(platform_label($p)) ?></span>
                <span class="ms-auto text-xs text-ink-500"><?= e(t('تخصيص (اختياري)')) ?></span>
                <svg class="w-4 h-4 text-ink-400 transition group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></svg>
              </summary>
              <div class="px-5 pb-5 space-y-3 border-t border-ink-100 pt-4">
              <label class="block"><span class="label"><?= e(t('نص خاص بالحساب ده (اختياري)')) ?></span>
                <textarea data-ai="improve,shorten,hashtags,translate_en,translate_ar" name="<?= e($n) ?>[custom]" rows="3" class="input" placeholder="<?= e(t('سيبه فاضي عشان يستخدم النص الأساسي')) ?>"><?= e($o($id, 'custom')) ?></textarea></label>

              <?php if ($p === 'tiktok'): ?>
                <label class="flex items-start gap-2 text-xs text-ink-700 rounded-xl bg-ink-50 border border-ink-200 px-3 py-2"><input type="checkbox" class="mt-0.5" name="<?= e($n) ?>[consent]" value="1" <?= $chk($id, 'consent', false) ?>> <span><?= e(t('أقرّ بأنني راجعت الفيديو وأنه يوافق سياسات تيك توك، ومنها سياسة استخدام الموسيقى.')) ?></span></label>
                <label class="block"><span class="label"><?= e(t('مين يشوف الفيديو؟')) ?></span>
                  <select name="<?= e($n) ?>[privacy]" class="input">
                    <?php if (!in_array($o($id, 'privacy'), ['PUBLIC_TO_EVERYONE', 'MUTUAL_FOLLOW_FRIENDS', 'FOLLOWER_OF_CREATOR', 'SELF_ONLY'], true)): ?><option value="" selected><?= e(t('اختر من يشاهده')) ?></option><?php endif; // قيمة غير معروفة لا تظهر «الكل» ?>
                    <?php foreach (['PUBLIC_TO_EVERYONE' => t('الكل'), 'MUTUAL_FOLLOW_FRIENDS' => t('الأصحاب بس'), 'FOLLOWER_OF_CREATOR' => t('المتابعين بس'), 'SELF_ONLY' => t('أنا بس')] as $k => $l): ?>
                      <option value="<?= $k ?>" <?= $o($id, 'privacy') === $k ? 'selected' : '' ?>><?= e($l) ?></option>
                    <?php endforeach; ?>
                  </select></label>
                <div class="flex flex-wrap gap-4 text-sm">
                  <label class="flex items-center gap-2"><input type="checkbox" name="<?= e($n) ?>[comment]" value="1" <?= $chk($id, 'comment') ?>> <?= e(t('اسمح بالتعليقات')) ?></label>
                  <label class="flex items-center gap-2"><input type="checkbox" name="<?= e($n) ?>[duet]" value="1" <?= $chk($id, 'duet') ?>> <?= e(t('اسمح بالـ Duet')) ?></label>
                  <label class="flex items-center gap-2"><input type="checkbox" name="<?= e($n) ?>[stitch]" value="1" <?= $chk($id, 'stitch') ?>> <?= e(t('اسمح بالـ Stitch')) ?></label>
                </div>
              <?php elseif ($p === 'youtube'): ?>
                <label class="block"><span class="label"><?= e(t('عنوان الفيديو')) ?></span>
                  <input name="<?= e($n) ?>[title]" maxlength="100" class="input" value="<?= e($o($id, 'title')) ?>"></label>
                <label class="block"><span class="label"><?= e(t('مين يشوف الفيديو؟')) ?></span>
                  <select name="<?= e($n) ?>[visibility]" class="input">
                    <?php foreach (['public' => t('عام للكل'), 'unlisted' => t('باللينك بس'), 'private' => t('خاص')] as $k => $l): ?>
                      <option value="<?= $k ?>" <?= $o($id, 'visibility') === $k ? 'selected' : '' ?>><?= e($l) ?></option>
                    <?php endforeach; ?>
                  </select></label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="<?= e($n) ?>[kids]" value="1" <?= $chk($id, 'kids', false) ?>> <?= e(t('الفيديو معمول للأطفال')) ?></label>
                <label class="block"><span class="label"><?= e(t('أول تعليق (اختياري)')) ?></span>
                  <input name="<?= e($n) ?>[first_comment]" data-ai="hashtags,cta,improve,translate_en,translate_ar" class="input" value="<?= e($o($id, 'first_comment')) ?>"></label>
              <?php elseif ($p === 'pinterest'): ?>
                <label class="block"><span class="label"><?= e(t('اللوحة (Board)')) ?></span>
                  <select name="<?= e($n) ?>[board]" class="input">
                    <option value=""><?= e(t('أول لوحة (تلقائي)')) ?></option>
                    <?php foreach ($boards[$id] ?? [] as $b): ?>
                      <option value="<?= e($b['id']) ?>" <?= $o($id, 'board') === $b['id'] ? 'selected' : '' ?>><?= e($b['name'] ?? $b['id']) ?></option>
                    <?php endforeach; ?>
                  </select></label>
                <label class="block"><span class="label"><?= e(t('عنوان الـ Pin')) ?></span>
                  <input name="<?= e($n) ?>[title]" maxlength="100" class="input" value="<?= e($o($id, 'title')) ?>"></label>
                <label class="block"><span class="label"><?= e(t('رابط الـ Pin (اختياري)')) ?></span>
                  <input name="<?= e($n) ?>[link]" type="url" class="input" dir="ltr" value="<?= e($o($id, 'link')) ?>"></label>
              <?php elseif ($p === 'instagram' || $p === 'facebook'): ?>
                <label class="block"><span class="label"><?= e(t('نوع المنشور')) ?></span>
                  <select name="<?= e($n) ?>[type]" class="input">
                    <?php $types = $p === 'instagram'
                        ? ['' => t('منشور عادي أو Reel (حسب الميديا)'), 'reel_only' => t('Reel في تبويب الريلز بس'), 'story' => t('ستوري (24 ساعة)')]
                        : ['' => t('منشور عادي'), 'reel' => t('Reel'), 'story' => t('ستوري (24 ساعة)')];
                    foreach ($types as $k => $l): ?>
                      <option value="<?= $k ?>" <?= $o($id, 'type') === $k ? 'selected' : '' ?>><?= e($l) ?></option>
                    <?php endforeach; ?>
                  </select></label>
                <label class="block"><span class="label"><?= e(t('أول تعليق (اختياري، لا يعمل مع الستوري)')) ?></span>
                  <input name="<?= e($n) ?>[first_comment]" data-ai="hashtags,cta,improve,translate_en,translate_ar" class="input" value="<?= e($o($id, 'first_comment')) ?>"></label>
              <?php elseif ($p === 'linkedin'): ?>
                <label class="block"><span class="label"><?= e(t('أول تعليق (اختياري)')) ?></span>
                  <input name="<?= e($n) ?>[first_comment]" data-ai="hashtags,cta,improve,translate_en,translate_ar" class="input" value="<?= e($o($id, 'first_comment')) ?>"></label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="<?= e($n) ?>[no_preview]" value="1" <?= $chk($id, 'no_preview', false) ?>> <?= e(t('متعرضش معاينة للروابط')) ?></label>
              <?php endif; ?>
              </div>
            </details>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="space-y-4 min-w-0 flex flex-col" id="cp-right">
        <div class="card p-5">
          <div class="flex items-center justify-between mb-3"><span class="font-bold text-ink-900"><?= e(t('انشر على')) ?></span>
            <button type="button" id="selectAll" class="text-xs link" data-none="<?= e(t('إلغاء الكل')) ?>"><?= e(t('اختار الكل')) ?></button></div>
          <div class="space-y-2 grid grid-cols-3 gap-2 !space-y-0 max-h-96 overflow-auto p-1 -m-1">
            <?php foreach ($accounts as $a): ?>
              <label class="cp-acc">
                <input type="checkbox" name="accounts[]" value="<?= e($a['_id']) ?>" <?= in_array($a['_id'], $old['accounts'], true) ? 'checked' : '' ?> class="acc sr-only" data-plat="<?= e($a['platform'] ?? '') ?>" data-name="<?= e($a['displayName'] ?? $a['username'] ?? '') ?>" data-user="<?= e($a['username'] ?? '') ?>" data-pic="<?= e(acc_pic($a)) ?>">
                <span class="cp-ok" aria-hidden="true">✓</span>
                <span class="relative"><?= avatar(acc_pic($a), $a['displayName'] ?? $a['username'] ?? '', 'w-11 h-11') ?><span class="absolute -bottom-1 -end-1 w-5 h-5 rounded-full bg-white grid place-items-center shadow ring-1 ring-ink-100"><?= platform_icon($a['platform'] ?? '', 'w-3.5 h-3.5') ?></span></span>
                <span class="text-xs leading-tight min-w-0 w-full"><span class="block font-semibold text-ink-900 truncate"><?= e($a['displayName'] ?? $a['username'] ?? '') ?></span>
                  <span class="block text-[11px] text-ink-500 truncate"><?= e(platform_label($a['platform'])) ?></span></span>
              </label>
            <?php endforeach; ?>
            <?php foreach ($accDown as $a): $anm = (string)($a['displayName'] ?? $a['username'] ?? ''); ?>
              <a class="cp-acc cp-acc-off" href="<?= e(url('accounts')) ?>" title="<?= e(t('أعد ربط %s', $anm)) ?>">
                <span class="relative"><?= avatar(acc_pic($a), $anm, 'w-11 h-11') ?><span class="absolute -bottom-1 -end-1 w-5 h-5 rounded-full bg-white grid place-items-center shadow ring-1 ring-ink-100"><?= platform_icon($a['platform'] ?? '', 'w-3.5 h-3.5') ?></span></span>
                <span class="text-xs leading-tight min-w-0 w-full"><span class="block font-semibold text-ink-900 truncate"><?= e($anm) ?></span><span class="block text-[11px] text-amber-800"><?= e(t('يحتاج إعادة ربط')) ?></span></span>
              </a>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="card p-5 space-y-3" id="cp-when">
          <span class="font-bold block text-ink-900"><?= e(t('إمتى؟')) ?></span>
          <div class="grid grid-cols-4 gap-1.5" role="radiogroup" aria-label="<?= e(t('إمتى؟')) ?>">
          <?php foreach (['queue' => [t('الطابور'), 'layers', t('ضيف للطابور (أقرب ميعاد فاضي)')], 'schedule' => [t('جدولة'), 'calendar', t('جدولة لوقت محدد')], 'now' => [t('نشر فوري'), 'zap', t('انشر الآن')], 'draft' => [t('مسودة'), 'file', t('احفظ كمسودة')]] as $k => [$l, $ic, $tip]): ?>
            <label class="cp-mode" title="<?= e($tip) ?>"><input type="radio" name="mode" value="<?= $k ?>" <?= $old['mode'] === $k ? 'checked' : '' ?> class="mode sr-only"><?= ui_icon($ic, 'w-5 h-5') ?><span><?= e($l) ?></span></label>
          <?php endforeach; ?></div>
          <div id="whenBox">
            <input type="datetime-local" data-dp-now name="when" id="whenInput" max="<?= e((new DateTime('+5 years'))->format('Y-m-d\TH:i')) ?>" aria-label="<?= e(t('الميعاد')) ?>" value="<?= e($old['when'] ?: $defaultWhen) ?>" class="input" dir="ltr">
            <p class="text-xs text-ink-500 mt-1"><?= e(t('بتوقيت:')) ?> <?php $tzN = site_timezone(); if (class_exists('IntlTimeZone')) { try { $tzD = IntlTimeZone::createTimeZone($tzN)->getDisplayName(false, IntlTimeZone::DISPLAY_GENERIC_LOCATION, lang() === 'ar' ? 'ar' : 'en'); if ($tzD) $tzN = $tzD; } catch (Throwable $e) {} } echo e($tzN); ?></p>
            <details class="mt-3 group/x rounded-xl border border-ink-200" <?= $old['extra'] ? 'open' : '' ?>><summary class="cursor-pointer select-none list-none flex items-center gap-2 px-3 py-2 text-xs font-medium text-ink-700"><?= ui_icon('refresh', 'w-4 h-4 text-ink-400') ?><?= e(t('مواعيد تانية وتكرار')) ?><svg class="w-3.5 h-3.5 ms-auto text-ink-400 transition group-open/x:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></svg></summary><div class="px-3 pb-3">
            <div id="cp-extra" class="space-y-1.5">
              <?php foreach ($old['extra'] as $x): ?><div class="cp-x flex items-center gap-1.5"><input type="datetime-local" data-dp-now name="extra_when[]" aria-label="<?= e(t('ميعاد تاني')) ?>" value="<?= e($x) ?>" class="input !mt-0 !h-9 text-sm" dir="ltr"><button type="button" class="cp-x-del w-8 h-8 rounded-lg text-ink-400 hover:bg-red-50 hover:text-red-600" aria-label="<?= e(t('حذف')) ?>">✕</button></div><?php endforeach; ?>
            </div>
            <div class="flex flex-wrap items-center gap-1.5 mt-2 text-[11px]">
              <span class="text-ink-500"><?= e(t('انشره كمان:')) ?></span>
              <button type="button" class="cp-x-add rounded-full border border-dashed border-brand-300 px-2.5 py-1 text-brand-700 hover:bg-brand-50" data-add="custom">＋ <?= e(t('ميعاد تاني')) ?></button>
              <button type="button" class="cp-x-add rounded-full border border-ink-200 px-2.5 py-1 text-ink-700 hover:border-brand-300" data-add="d1"><?= e(t('بعد يوم')) ?></button>
              <button type="button" class="cp-x-add rounded-full border border-ink-200 px-2.5 py-1 text-ink-700 hover:border-brand-300" data-add="d7"><?= e(t('بعد أسبوع')) ?></button>
              <button type="button" class="cp-x-add rounded-full border border-ink-200 px-2.5 py-1 text-ink-700 hover:border-brand-300" data-add="w4"><?= e(t('كل أسبوع لمدة شهر')) ?></button>
            </div>
            <div class="mt-2 flex flex-wrap items-center gap-1.5 rounded-xl bg-ink-50 border border-ink-200 p-2 text-xs" id="cp-rep">
              <span class="font-medium text-ink-700"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11a8 8 0 00-14.9-4M4 4v4h4M4 13a8 8 0 0014.9 4M20 20v-4h-4"/></svg> <?= e(t('كرّره')) ?></span>
              <select id="cp-rep-k" aria-label="<?= e(t('نمط التكرار')) ?>" class="input !mt-0 !h-8 !py-0 text-xs !w-auto"><option value="d"><?= e(t('كل كام يوم')) ?></option><option value="w"><?= e(t('كل أسبوع في نفس اليوم')) ?></option><option value="m"><?= e(t('كل شهر في نفس التاريخ')) ?></option><option value="mf"><?= e(t('أول يوم في كل شهر')) ?></option></select>
              <input type="number" id="cp-rep-n" aria-label="<?= e(t('كل كم يوم')) ?>" min="1" max="365" value="3" class="input !mt-0 !h-8 !py-0 text-xs !w-16">
              <span id="cp-rep-u"><?= e(t('يوم،')) ?></span>
              <input type="number" id="cp-rep-c" aria-label="<?= e(t('عدد مرات النشر')) ?>" min="1" max="60" value="10" class="input !mt-0 !h-8 !py-0 text-xs !w-16">
              <span><?= e(t('مرة')) ?></span>
              <button type="button" id="cp-rep-go" class="btn-primary !py-1 !text-xs"><?= e(t('طبّق')) ?></button>
              <span class="w-full text-[11px] text-ink-500"><?= e(t('كل مرة بتتعمل منشور منفصل في نفس الساعة، لحد 60 مرة. مش مربوط بحد Zernio لإعادة النشر.')) ?></span>
            </div></div></details>
            <?php $nb = (module_enabled('analytics') && function_exists('next_best_time')) ? next_best_time($z) : null; if ($nb): ?>
              <button type="button" class="mt-2 w-full inline-flex items-center justify-center gap-2 rounded-xl border border-lime-300 bg-lime-50 text-lime-700 px-3 py-2 text-sm hover:bg-lime-100 transition"
                data-ux="set" data-ux-to="#whenInput" data-ux-v="<?= e($nb->format('Y-m-d\TH:i')) ?>">
                <?= ui_icon('zap', 'w-4 h-4 text-amber-600 inline') ?> <?= e(t('انشر في أحسن وقت: %s', weekday_name((int)$nb->format('w')) . ' ' . cp_hm($nb))) ?>
              </button>
              <p class="text-[11px] text-ink-400 mt-1"><?= e(t('محسوب من تفاعل منشوراتك اللي فاتت.')) ?></p>
            <?php endif; ?>
            <?php if (module_enabled('analytics') && function_exists('next_best_time')): ?>
            <div id="cp-best" class="hidden mt-2 rounded-xl border border-lime-200 bg-lime-50/50 p-2 space-y-1 text-xs"><div class="text-[11px] text-ink-500">⚡ <?= e(t('أفضل وقت لكل حساب على حدة:')) ?></div><div id="cp-best-l" class="flex flex-wrap gap-1.5"></div><p id="cp-best-f" class="text-[11px] text-ink-600" hidden></p></div>
            <script<?= csp_nz() ?>>(function () {
              var box = document.getElementById('cp-best'), lst = document.getElementById('cp-best-l'), tmr = null, names = {};
              document.querySelectorAll('input[name="accounts[]"]').forEach(function (c) { var l = c.closest('label'); var ls = l ? l.innerText.split('\n').map(function (x) { return x.trim(); }).filter(function (x) { return x.length > 2; }) : []; names[c.value] = (c.dataset.plat ? c.dataset.plat.charAt(0).toUpperCase() + c.dataset.plat.slice(1) + ' · ' : '') + (ls[0] || '').slice(0, 24); });
              function load() {
                var acc = Array.prototype.map.call(document.querySelectorAll('input[name="accounts[]"]:checked'), function (c) { return c.value; });
                if (acc.length < 1) { box.classList.add('hidden'); return; }
                var q = acc.map(function (a) { return 'acc[]=' + encodeURIComponent(a); }).join('&');
                fetch(location.pathname + '?p=compose&ajax=best&' + q).then(function (r) { return r.json(); }).then(function (r) {
                  var fw = document.getElementById('cp-best-f'), fl = (r.few || []).map(function (a) { return names[a] || ''; }).filter(Boolean); fw.hidden = !fl.length; fw.textContent = fl.length ? <?= json_encode(t('لا نقترح وقتًا لهذه الحسابات قبل %s منشورات منشورة على الأقل:', BEST_MIN), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?> + ' ' + fl.join(' · ') : ''; if (!r.ok || !(r.items.length || fl.length)) { box.classList.add('hidden'); return; }
                  lst.innerHTML = r.items.map(function (it) { return '<button type="button" class="chip text-xs" data-at="' + it.at + '" title="' + it.at.replace('T', ' ') + '">' + String(names[it.acc] || '').replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }) + ': <b>' + it.label + '</b></button>'; /* اسم الحساب نص مش HTML */ }).join('');
                  box.classList.remove('hidden');
                }).catch(function () {});
              }
              lst.addEventListener('click', function (e) { var b = e.target.closest('[data-at]'); if (!b) return; var w = document.getElementById('whenInput'); if (w) { w.value = b.dataset.at; w.dispatchEvent(new Event('change', { bubbles: true })); } });
              document.addEventListener('change', function (e) { if (e.target.name === 'accounts[]') { clearTimeout(tmr); tmr = setTimeout(load, 400); } });
              load();
            })();</script>
            <?php endif; ?>
          </div>
          <label id="cp-qsel" class="hidden block"><span class="label"><?= e(t('أي طابور؟')) ?></span><select name="queue_id" class="input !mt-0" data-v="<?= e($old['qid'] ?? ($editPost['queueId'] ?? '')) ?>"><option value=""></option></select></label>
          <p class="text-xs text-ink-600 leading-6" id="cp-hint" role="status"></p>
          <p class="text-xs text-ink-500" id="cp-qhelp"><?= e(t('الطابور: مواعيد ثابتة في الأسبوع، والمنشور بياخد أقرب ميعاد فاضي.')) ?>
            <?php if (can('posts.manage')): ?><a class="link" href="<?= e(url('queue')) ?>" data-modal="<?= e(url('queue')) ?>" data-modal-title="<?= e(t('مواعيد الطابور')) ?>"><?= e(t('إدارة المواعيد')) ?></a><?php endif; ?></p>
          <?php if (!empty($cpNoQueue)): ?>
          <div class="mt-2 rounded-xl border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900">
            <p class="font-semibold mb-1"><?= e(t('لسه مفيش مواعيد للطابور')) ?></p>
            <p class="mb-2 leading-relaxed"><?= e(t('عشان تستخدم الطابور لازم تحدّد مواعيد النشر الثابتة في الأسبوع الأول (مثلاً كل يوم 10 صباحاً و6 مساءً). افتح الصفحة، ضيف المواعيد، وارجع ضيف منشورك.')) ?></p>
            <?php if (can('posts.manage')): ?><a href="<?= e(url('queue')) ?>" data-modal="<?= e(url('queue')) ?>" data-modal-title="<?= e(t('مواعيد الطابور')) ?>" class="inline-flex items-center gap-1.5 rounded-lg bg-amber-600 px-3 py-1.5 font-semibold text-white hover:bg-amber-700">
              <?= ui_icon('calendar', 'w-4 h-4') ?><?= e(t('ظبّط مواعيد الطابور دلوقتي')) ?>
            </a><?php else: ?><p class="font-medium"><?= e(t('لا توجد مواعيد للطابور بعد. اطلب من مدير المنشورات تحديدها، أو اختر «جدولة» لوقت محدد.')) ?></p><?php endif; ?>
          </div>
          <?php endif; ?>
        </div>

        <details class="card group" <?= !empty($old['rec']['on']) ? 'open' : '' ?>>
          <summary class="flex items-center justify-between p-5 cursor-pointer select-none font-bold"><?= e(t('خيارات إضافية')) ?>
            <svg class="w-4 h-4 text-ink-400 transition group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></svg></summary>
          <div class="px-5 pb-5 space-y-3">
          <label class="flex items-center gap-2 font-medium"><input type="checkbox" name="rec[on]" value="1" <?= !empty($old['rec']['on']) ? 'checked' : '' ?>> <?= e(t('إعادة النشر تلقائياً')) ?></label>
          <p class="text-xs text-ink-500"><?= e(t('بعد النشر، المنشور هيتنشر تاني كل فترة. مش متاح ليوتيوب وتيك توك.')) ?></p>
          <div class="flex gap-2 items-center text-sm">
            <span><?= e(t('كل')) ?></span>
            <input type="number" min="1" max="52" aria-label="<?= e(t('يتكرر كل')) ?>" name="rec[gap]" value="<?= e($old['rec']['gap'] ?? '1') ?>" class="input !mt-0 w-20">
            <select aria-label="<?= e(t('وحدة التكرار')) ?>" name="rec[freq]" class="input !mt-0 w-28">
              <option value="week" <?= ($old['rec']['freq'] ?? '') === 'week' ? 'selected' : '' ?>><?= e(t('أسبوع')) ?></option>
              <option value="month" <?= ($old['rec']['freq'] ?? 'month') === 'month' ? 'selected' : '' ?>><?= e(t('شهر')) ?></option>
            </select>
          </div>
          <label class="block text-sm"><?= e(t('يقف بعد كام مرة؟ (فاضي = مفيش حد)')) ?>
            <input type="number" min="1" max="50" name="rec[count]" value="<?= e($old['rec']['count'] ?? '') ?>" class="input"></label>
          </div>
        </details>

        <p class="text-xs text-ink-500"><?= e(t('قبل التنفيذ بنفحص المنشور عند خدمة النشر، ولو فيه مشكلة مش هيتنشر.')) ?></p>
      </div>

      <div id="cp-bar" class="lg:col-span-2 sticky bottom-3 z-30">
        <div class="rounded-2xl border border-ink-200 bg-white/90 backdrop-blur-md shadow-[0_12px_40px_-12px_rgba(8,21,16,.35)] px-4 py-3 flex flex-wrap items-center gap-x-4 gap-y-2">
          <ol class="flex items-center gap-1.5 text-xs" id="cp-steps" aria-label="<?= e(t('الخطوات')) ?>">
            <li><button type="button" data-go="acc" class="cp-st inline-flex items-center gap-1 rounded-full border px-2.5 py-1"><span class="cp-ic">1</span><?= e(t('الحسابات')) ?></button></li>
            <li><button type="button" data-go="txt" class="cp-st inline-flex items-center gap-1 rounded-full border px-2.5 py-1"><span class="cp-ic">2</span><?= e(t('المحتوى')) ?></button></li>
            <li><button type="button" data-go="when" class="cp-st inline-flex items-center gap-1 rounded-full border px-2.5 py-1"><span class="cp-ic">3</span><?= e(t('الميعاد')) ?></button></li>
          </ol>
          <div id="cp-sum" class="hidden md:block min-w-0 flex-1 text-xs text-ink-600"></div>
          <span id="cp-draft" class="text-[11px] text-ink-400"></span>
          <div class="flex items-center gap-2 ms-auto max-sm:w-full max-sm:[&>*]:flex-1">
            <button type="button" class="btn-ghost !text-sm lg:hidden" id="cp-pvb"><?= e(t('معاينة')) ?></button>
            <button type="submit" name="action" value="validate" class="btn-ghost !text-sm"><?= e(t('افحص بس')) ?></button>
            <button type="submit" name="action" value="submit" id="submitBtn" class="btn-primary !text-sm !px-5"><span id="cp-go-t"><?= e(t('تنفيذ')) ?></span> <kbd class="hidden sm:inline text-[10px] opacity-70">Ctrl ↵</kbd></button>
          </div>
        </div>
      </div>
    </form>
    <div id="cp-bank" class="hidden fixed inset-0 z-[80] bg-black/60 backdrop-blur-sm grid place-items-center p-4" dir="<?= is_rtl() ? 'rtl' : 'ltr' ?>">
      <div class="bg-white rounded-2xl shadow-2xl w-full max-w-3xl max-h-[92vh] flex flex-col overflow-hidden" role="dialog" aria-modal="true" aria-label="<?= e(t('اسحب منشورًا من المخزون')) ?>">
        <div class="flex items-center gap-3 px-5 py-3 border-b border-ink-100">
          <b class="text-ink-900"><?= e(t('اسحب منشورًا من المخزون')) ?></b>
          <input id="cp-bank-q" type="search" class="input !mt-0 !py-1.5 flex-1 min-w-[8rem]" placeholder="<?= e(t('ابحث في المحتوى…')) ?>">
          <button type="button" id="cp-bank-x" class="w-8 h-8 grid place-items-center rounded-full hover:bg-ink-100 text-ink-500" aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-4 h-4') ?></button>
        </div>
        <div id="cp-bank-list" class="p-4 grid sm:grid-cols-2 gap-3 overflow-y-auto"></div>
      </div>
    </div>
    <script<?= csp_nz() ?>>
    (function () {
      var modal = document.getElementById('cp-bank'), btn = document.getElementById('cp-bank-btn'), listEl = document.getElementById('cp-bank-list'), q = document.getElementById('cp-bank-q'); document.body.appendChild(modal); // فوق الشريط العلوي والقائمة
      if (!btn || !modal) return;
      var form = document.getElementById('content').form, items = [], loaded = false;
      function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
      function toast(m, k) { if (window.fxToast) fxToast(m, k || 'success'); }
      function csrf() { var i = form.querySelector('[name=_csrf]'); return i ? i.value : ''; }
      function open() { modal.classList.remove('hidden'); document.body.style.overflow = 'hidden'; if (!loaded) load(); q.focus(); }
      function close() { modal.classList.add('hidden'); document.body.style.overflow = ''; btn.focus(); }
      // التركيز يبقى داخل النافذة ما دامت مفتوحة
      modal.addEventListener('keydown', function (e) { if (e.key !== 'Tab') return; var f = [].slice.call(modal.querySelectorAll('button, input, [href]')).filter(function (x) { return !x.disabled && x.offsetParent !== null; }); if (!f.length) return; var a = f[0], z = f[f.length - 1]; if (e.shiftKey && document.activeElement === a) { e.preventDefault(); z.focus(); } else if (!e.shiftKey && document.activeElement === z) { e.preventDefault(); a.focus(); } });
      var next = 0, total = 0, seq = 0, qT, LD = '<p class="col-span-full text-center text-sm text-ink-400 py-8"><?= e(t('جارٍ التحميل…')) ?></p>';
      function load(more) { // صفحة بعد صفحة، والبحث في المخزون كله
        var my = ++seq, mb = document.getElementById('cp-bank-more'); if (mb) mb.disabled = true; if (!more) listEl.innerHTML = LD;
        var fd = new FormData(); fd.append('_csrf', csrf()); fd.append('action', 'bank_list'); fd.append('q', q.value.trim()); fd.append('off', more ? next : 0);
        fetch(location.href, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json(); })
          .then(function (j) { if (my !== seq) return; loaded = !!(j && j.ok); if (!loaded) { bad((j && j.error) || ''); return; }
            var had = {}; if (more) items.forEach(function (i) { had[i.id] = 1; }); items = (more ? items : []).concat((j.items || []).filter(function (i) { return !had[i.id]; })); next = j.next || 0; total = j.total || 0; paint(j.all || 0); })
          .catch(function () { if (my !== seq) return; if (more) { if (mb) mb.disabled = false; toast('<?= e(t('حدثت مشكلة. حاول مرة أخرى.')) ?>', 'error'); return; } loaded = false; bad(''); });
      }
      function bad(m) { listEl.innerHTML = '<p role="alert" class="col-span-full text-center text-sm text-ink-600 py-8">' + esc(m || '<?= e(t('حدثت مشكلة. حاول مرة أخرى.')) ?>') + '<br><button type="button" id="cp-bank-re" class="btn-ghost mt-2"><?= e(t('إعادة المحاولة')) ?></button></p>'; }
      function paint(all) {
        var vis = items;
        if (!vis.length) { listEl.innerHTML = '<p class="col-span-full text-center text-sm text-ink-400 py-8">' + esc(all ? '<?= e(t('لا نتائج.')) ?>' : '<?= e(t('المخزون فارغ. اعتمد منشورات من «إنشاء المحتوى».')) ?>') + '</p>'; return; }
        listEl.innerHTML = vis.map(function (i) {
          var m = (i.media || [])[0];
          var v = m && m.kind === 'video', n = (i.media || []).length, txt = i.linkedin || i.x || '';
          return '<article class="cpb" data-id="' + i.id + '">'
            + '<div class="flex gap-3">'
            + (m ? '<span class="cpb-th">' + (v ? '<video src="' + esc(m.url) + '#t=0.5" preload="metadata" muted playsinline tabindex="-1" aria-hidden="true"></video><i><?= ui_icon('play', 'w-3.5 h-3.5') ?></i>' : '<img src="' + esc(m.thumb || m.url) + '" alt="" loading="lazy">') + '</span>' : '')
            + '<div class="min-w-0 flex-1"><b class="cpb-t" dir="auto">' + esc(i.title || txt.split('\n')[0].slice(0, 90) || '-') + '</b><div class="cpb-m">' + (n ? '<span>' + (n > 1 ? n + ' <?= e(t('ملفات')) ?>' : (v ? '<?= e(t('فيديو')) ?>' : '<?= e(t('صورة')) ?>')) + '</span>' : '') + (i.plan ? '<bdi title="' + esc(i.plan) + '">' + esc(i.plan) + '</bdi>' : '') + (i.gone ? '<span class="text-rose-600"><?= e(t('ملف محذوف')) ?>: ' + i.gone + '</span>' : '') + '</div></div></div>'
            + '<p class="cpb-x" dir="auto">' + esc(txt.slice(0, 260)) + '</p>'
            + '<div class="flex flex-wrap items-center gap-2 mt-auto pt-1">'
            + (i.linkedin || !i.x ? '<button type="button" data-pick="linkedin" class="btn-primary !py-1.5 !px-3 text-xs"><?= e(t('استخدم النص الطويل')) ?></button>' : '')
            + (i.x ? '<button type="button" data-pick="x" class="btn-ghost !py-1.5 !px-3 text-xs"><?= e(t('النص القصير')) ?></button>' : '')
            + '</div></article>';
        }).join('') + '<div class="col-span-full text-center text-xs text-ink-500 py-2" role="status">' + <?= json_encode(t('المعروض %1$s من %2$s'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>.replace('%1$s', items.length).replace('%2$s', total) + (next ? '<br><button type="button" id="cp-bank-more" class="btn-ghost mt-2"><?= e(t('عرض المزيد')) ?></button>' : '') + '</div>';
        listEl.querySelectorAll('.cpb-th img, .cpb-th video').forEach(function (x) { x.addEventListener('error', function () { x.remove(); }, { once: true }); }); // ملف لا يُعرض: يبقى المربع الرمادي بلا صورة مكسورة
      }
      function customs() { return [].slice.call(form.querySelectorAll('.panel textarea[name$="[custom]"]')); }
      var tag = document.getElementById('cp-bank-tag'); window.cpBankSet = function (id, title) { tag.querySelector('input').value = id || ''; tag.querySelector('span').textContent = id ? <?= json_encode(t('من المخزون: %s'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>.replace('%s', function () { return title; }) : ''; tag.dataset.t = id ? title : ''; tag.classList.toggle('hidden', !id); tag.classList.toggle('inline-flex', !!id); if (window.cpSaveDraft) window.cpSaveDraft(); };
      tag.querySelector('button').onclick = function () { window.cpBankSet(0, ''); btn.focus(); };
      function pick(it, which) {
        var ta = document.getElementById('content');
        var go = function () {
          ta.value = it[which] || it.linkedin || it.x || ''; ta.dispatchEvent(new Event('input', { bubbles: true }));
          [].slice.call(document.querySelectorAll('#libMedia [data-bank]')).forEach(function (w) { w.remove(); }); // ملفات المنشور المسحوب قبله
          if (window.cpAddLib) (it.media || []).forEach(function (m) { window.cpAddLib(m); });
          // نص كل منصة كما في المخزون. «النص القصير» اختيار صريح: يذهب إلى كل الحسابات
          customs().forEach(function (c) { var a = form.querySelector('.acc[value="' + c.closest('.panel').dataset.acc + '"]'), v = which === 'x' || !a ? '' : (it.cst || {})[a.dataset.plat] || ''; if (c.value !== v) { c.value = v; c.dispatchEvent(new Event('input', { bubbles: true })); } if (v) c.closest('.panel').open = true; });
          window.cpBankSet(it.id, it.title || String(it.linkedin || it.x || '').slice(0, 50));
          close(); if (it.gone) toast(<?= json_encode(t('سُحب المنشور، لكن ملفات منه محذوفة من مكتبة الوسائط: %s. أرفق بديلًا قبل النشر.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>.replace('%s', it.gone), 'error'); else toast('<?= e(t('تم سحب المنشور إلى المحرر.')) ?>');
        };
        // لو فيه نص مكتوب بالفعل في المحرر، نستأذن قبل ما نستبدله
        if (ta.value.trim() || customs().some(function (c) { return c.value.trim(); })) { (window.fxAsk ? fxAsk('<?= e(t('هيتشال النص اللي كاتبه في المحرر. تكمل؟')) ?>') : Promise.resolve(confirm('<?= e(t('هيتشال النص اللي كاتبه في المحرر. تكمل؟')) ?>'))).then(function (ok) { if (ok) go(); }); }
        else go();
      }
      btn.addEventListener('click', open); if (/[?&]bank=1/.test(location.search)) setTimeout(open, 0);
      // «افتح في المحرر» من بطاقة المخزون
      var one = (location.search.match(/[?&]bank_item=(\d+)/) || [])[1]; if (one && !(tag.querySelector('input').value > 0)) window.addEventListener('load', function () { var fd = new FormData(); fd.append('_csrf', csrf()); fd.append('action', 'bank_list'); fd.append('id', one);
        fetch(location.href, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (j) { var it = (j.items || [])[0]; if (!j.ok || !it) return toast(j.error || <?= json_encode(t('هذا المنشور لم يعد في المخزون.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, 'error'); pick(it, 'linkedin'); }).catch(function () { toast('<?= e(t('حدثت مشكلة. حاول مرة أخرى.')) ?>', 'error'); }); });
      document.getElementById('cp-bank-x').addEventListener('click', close);
      modal.addEventListener('click', function (e) { if (e.target === modal) close(); });
      document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !modal.classList.contains('hidden')) close(); });
      q.addEventListener('input', function () { clearTimeout(qT); qT = setTimeout(function () { load(); }, 300); });
      listEl.addEventListener('click', function (e) {
        if (e.target.closest('#cp-bank-more')) { load(true); return; }
        if (e.target.closest('#cp-bank-re')) { load(); return; }
        var b = e.target.closest('[data-pick]'); if (!b) return; var art = e.target.closest('article'); var it = items.find(function (x) { return x.id === +art.dataset.id; }); if (it) pick(it, b.dataset.pick);
      });
    })();
    </script>
    <?php $cpPlats = array_values(array_unique(array_map(function ($a) { return (string)($a['platform'] ?? ''); }, $accounts))); ?>
    <script<?= csp_nz() ?>>window.CPX = <?= json_encode(['rowT' => t('النشر على'), 'rowAll' => t('كل الحسابات (%s)'), 'edit' => $editId, 'refill' => $cpRefill, 'order' => $posted ? array_slice(array_values(array_filter((array)($_POST['media_order'] ?? []), 'is_string')), 0, 40) : [], 'ordT' => ['up' => t('قدّم الملف %s'), 'down' => t('أخّر الملف %s'), 'now' => t('أصبح الملف في الموضع %1$s من %2$s.'), 'doc' => t('ملف')], 'nowLocal' => (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d\TH:i:s'), 'repQ' => t('سيُستبدل التكرار بالمواعيد الإضافية الحالية. هل تتابع؟'), 'vidType' => t('صيغة الفيديو غير مدعومة. استخدم MP4 أو MOV أو WebM.'), 'vidDup' => t('هذا الفيديو مضاف من قبل.'), 'ws' => (int)ws('id'), 'uid' => (int)(current_user()['id'] ?? 0),
      'icons' => array_combine($cpPlats, array_map(function ($p) { return platform_icon($p, 'w-3.5 h-3.5'); }, $cpPlats)),
      'plat' => array_combine($cpPlats, array_map('platform_label', $cpPlats)),
      'tooLong' => t('تجاوز الحد المسموح. الأحرف الزائدة: %s'), 'tags' => t('%s هاشتاج'), 'emoji' => t('إيموجي'), 'hashtag' => t('هاشتاج'), 'line' => t('سطر جديد'), 'tools' => t('الأدوات'), 'aiMenu' => t('الذكاء الاصطناعي'),
      'searchAcc' => t('ابحث في الحسابات...'), 'remove' => t('حذف'), 'drop' => t('اسحب الصور أو الفيديو هنا، أو اضغط للاختيار'), 'dropPage' => t('أفلت الملفات هنا لإضافتها إلى المنشور'), 'dropSub' => t('تقدر كمان تلصق صورة في خانة النص (Ctrl+V)'), 'dropUp' => t('رفع من جهازك'), 'dropLib' => t('مكتبة الوسائط'), 'dropLibSub' => t('اختر منها، أو أفلت ملفًا هنا ليُحفظ فيها'),
      'xMax' => t('سيُنشر على X أول 4 ملفات فقط، وعلى بقية الحسابات كلها. رتّب الأهم أولًا.'), 'bsMax' => t('سيُنشر على Bluesky أول 4 ملفات فقط، وعلى بقية الحسابات كلها. رتّب الأهم أولًا.'), 'ytVid' => t('أضف فيديو: يوتيوب لا يقبل النص وحده ولا الصور.'), 'needVideo' => t('يوتيوب يقبل الفيديو فقط (فيديو أو شورتس). منشورات «المجتمع» تُنشر من يوتيوب نفسه، لأنه لا يتيحها للتطبيقات.'), 'igMedia' => t('إنستجرام يحتاج صورة أو فيديو'), 'needMediaFor' => t('%s يحتاج صورة أو فيديو. أضف صورة، أو احفظه مسودة، أو أزِل الحساب.'), 'ttOne' => t('تيك توك يقبل فيديو واحدًا في المنشور. أبقِ فيديو واحدًا فقط.'), 'ttAlone' => t('تيك توك لا يقبل صورًا أو ملفات مع الفيديو في المنشور نفسه. أبقِ الفيديو وحده، أو أزِل حساب تيك توك من هذا المنشور.'), 'vidFailed' => t('فشل رفع أحد الفيديوهات. أزِل بطاقته أو أعد رفعه ثم انشر.'), 'whenL' => t('ميعاد تاني'),
      'ttAskT' => t('إقرار تيك توك'), 'ttAsk' => t('يشترط تيك توك إقرارك قبل النشر: راجعتُ المحتوى، وهو يوافق سياسات تيك توك، ومنها سياسة استخدام الموسيقى.'), 'ttYes' => t('أقرّ وأتابع'), 'back' => t('رجوع'),
      'composeUrl' => url('compose'), 'vidUploading' => t('جارٍ رفع الفيديو…'), 'vidDone' => t('اترفع ✓'), 'vidFail' => t('فشل رفع الفيديو'),
      'vidWait' => t('ما زال الفيديو يُرفع، انتظر حتى يكتمل (علامة ✓ خضراء) ثم انشر.'), 'publishing' => t('جارٍ النشر… ممكن ياخد لحظات'), 'saving' => t('جارٍ الحفظ…'),
      'errAcc' => t('اختار حساب واحد على الأقل.'), 'errTxt' => t('اكتب نص المنشور أو ارفع صورة/فيديو.'), 'preview' => t('معاينة'), 'pickAcc' => t('اختر حسابًا لعرض المعاينة'), 'more' => t('المزيد'), 'emptyText' => t('اكتب نص المنشور أو ضيف صورة'), 'like' => t('إعجاب'), 'repost' => t('إعادة نشر'), 'send' => t('إرسال'), 'now' => t('الآن'), 'kStory' => t('ستوري'), 'kReel' => t('ريلز'), 'needMedia' => t('الستوري والريلز يحتاجان صورة أو فيديو'), 'kNo' => t('%s لا يدعم هذا النوع، فسيُنشر منشورًا عاديًا'), 'comment' => t('تعليق'), 'share' => t('مشاركة'), 'customText' => t('هذا الحساب يستخدم نصًّا خاصًّا به'),
      'modes' => ['now' => t('هيتنشر دلوقتي'), 'draft' => t('هيتحفظ كمسودة'), 'queue' => t('أقرب ميعاد فاضي في الطابور'), 'schedule' => t('مجدول')],
      'past' => t('هذا الموعد قد مضى'), 'pastX' => t('يوجد موعد إضافي قد مضى. عدّله أو احذفه.'),
      'appr' => $needAppr, 'apprGo' => t('أرسل للموافقة'), 'apprNote' => t('يحتاج منشورك إلى موافقة المدير قبل نشره.'), 'jump' => $posted || $editId !== '' || isset($_GET['when']),
      'recent' => (function () use ($accounts) { $ok = array_flip(array_map(function ($a) { return (string)$a['_id']; }, $accounts)); $o = []; foreach ((array)json_decode((string)setting('cp_recent_' . (int)ws('id'), '[]'), true) as $x) { $a = array_values(array_filter((array)($x['a'] ?? []), function ($i) use ($ok) { return isset($ok[$i]); })); if ($a && ($x['t'] ?? 0) > time() - 86400) $o[] = ['h' => (string)$x['h'], 'a' => $a, 'm' => (int)round((time() - (int)$x['t']) / 60)]; } return $o; })(),
      'black' => json_decode((string)setting('ps_blackout_' . (int)ws('id'), '[]'), true) ?: [],
      'rows' => $done['rows'] ?? null, 'stMode' => $done['mode'] ?? '', 'stT' => ['published' => t('نُشر'), 'failed' => t('فشل النشر'), 'wait' => t('قيد النشر')], 'stAll' => t('نُشر على كل الحسابات ✓'), 'stSome' => t('لم يُنشر على كل الحسابات'), 'stNone' => t('فشل النشر'), 'stSlow' => t('ما زالت بعض المنصات تعالج المنشور. تابع حالته في صفحة المنشورات.'),
      'xProg' => t('المواعيد الإضافية: أُنشئ %1$s من %2$s'), 'xEnd' => t('اكتملت المواعيد الإضافية: %1$s من %2$s'), 'xBad' => t('مواعيد لم تُنشأ:'), 'xCheck' => t('تعذّرت متابعة التقدّم هنا. راجع التقويم لمعرفة المواعيد التي أُنشئت.'), 'xStop' => t('توقّف إنشاء المواعيد الإضافية قبل اكتماله. راجع التقويم لمعرفة ما أُنشئ منها.'),
      'hint' => ['queue' => t('يأخذ المنشور أقرب موعد فارغ من مواعيدك الأسبوعية الثابتة.'), 'schedule' => '', 'now' => t('يُرسل إلى المنصات فور تأكيدك، ولا يمكن التراجع عنه من بعض المنصات.'), 'draft' => t('يُحفظ دون نشر. لا تحفظ المسودة الموعد ولا إعادة النشر، فاخترهما عند نشرها.')],
      'qNext' => t('أقرب موعد فارغ الآن: %s'), 'qNone' => t('لا يوجد طابور مفعّل له مواعيد. اختر «جدولة»، أو أضف مواعيد الطابور.'), 'qBlack' => t('أقرب موعد في الطابور يقع في وقت ممنوع فيه النشر.'), 'qDef' => t('%s (الأساسي)'),
      'cBlack' => t('هذا الموعد من الأوقات الممنوع فيها النشر'), 'nBlack' => t('الوقت الحالي من الأوقات الممنوع فيها النشر.'), 'xBlack' => t('مواعيد إضافية في أوقات ممنوع فيها النشر: %s'), 'xLost' => t('المواعيد الإضافية تعمل مع «جدولة» فقط، ولن تُنشأ. عددها: %s'), 'farW' => t('الموعد بعد أكثر من سنة. تأكد من التاريخ.'),
      'dupW' => t('نُشر هذا النص نفسه على حساب مختار أو جُدول له %s.'), 'recW' => t('إعادة النشر التلقائي غير متاحة ليوتيوب وتيك توك، فقد لا يُعاد نشر المنشور عليهما.'), 'onAcc' => t('الحسابات: %s'), 'askT' => t('مراجعة قبل المتابعة'), 'goOn' => t('متابعة'), 'draftOf' => t('مسودة. الحسابات المختارة: %s'),
      'quick' => [[t('بعد ساعة'), 'h1'], [t('بعد 3 ساعات'), 'h3'], [t('اليوم 8 مساءً'), '0:20'], [t('غدًا 10 صباحًا'), '1:10'], [t('غدًا 8 مساءً'), '1:20']],
      'goT' => ['now' => t('انشر الآن'), 'draft' => t('احفظ المسودة'), 'queue' => t('ضيف للطابور'), 'schedule' => t('جدوِل المنشور')], 'goN' => t('جدولة المنشورات (%s)'),
      'confirmNow' => t('سيُنشر المنشور فورًا على هذه الحسابات:'), 'confirmAppr' => t('سيُرسل المنشور إلى المدير، ويُنشر فور موافقته على هذه الحسابات:'), 'lastAcc' => t('اخترنا الحسابات التي استخدمتها آخر مرة.'), 'clearAcc' => t('شيلهم'), 'extraN' => t('مواعيد إضافية: %s'),
      'onN' => t('الحسابات: %s'), 'draftSaved' => t('نسخة محفوظة على هذا الجهاز'), 'restore' => t('عندك مسودة لسه ماتنشرتش:'), 'restoreBtn' => t('استرجاع'), 'discard' => t('تجاهل')], JSON_UNESCAPED_UNICODE) ?>;</script>
    <script src="assets/compose-ux.js?v=<?= asset_v('assets/compose-ux.js') ?>"></script>
    <?= js_shared('CPT', ['ptags' => function_exists('kb_profile_tags') ? kb_profile_tags() : [], 'ptagsT' => t('من ملف شركتك'), 'csrf' => csrf_token(), 'tpl' => cpt_templates(), 'tplAr' => (function () { require_once __DIR__ . '/../modules/post_templates.php'; return post_templates_ar(); })(), 'tplEn' => post_templates_en(), 'journey' => (function () { require_once __DIR__ . '/../modules/post_templates_journey.php'; return post_templates_journey(); })(), 'uiLang' => lang(), 'sigs' => (object)(function () { $s = json_decode((string)setting('cpt_sigs_' . (int)ws('id'), '{}'), true) ?: []; $ok = acc_allowed(); return $ok === null ? $s : array_intersect_key($s, array_flip($ok)); })(), 'sig' => (string)setting('cpt_sig_' . (int)ws('id'), ''), 'mine' => json_decode((string)setting('cpt_tpl_' . (int)ws('id'), '[]'), true) ?: [], 'tags' => json_decode((string)setting('cpt_tags_' . (int)ws('id'), '[]'), true) ?: [], 'ver' => ['tpl' => md5((string)setting('cpt_tpl_' . (int)ws('id'), '[]')), 'tags' => md5((string)setting('cpt_tags_' . (int)ws('id'), '[]'))],
        'tr' => ['tplT' => t('قوالب جاهزة'), 'byStage' => t('حسب مرحلة العميل'), 'byInd' => t('حسب المجال'), 'stagesT' => t('رحلة العميل'), 'newTpl' => t('قالب جديد'), 'editTpl' => t('تعديل القالب'), 'copyNote' => t('ده قالب جاهز، تعديلك هيتحفظ نسخة في «قوالبي» والأصلي هيفضل زي ما هو.'), 'tplSearch' => t('ابحث في القوالب…'), 'noMine' => t('لسه مفيش قوالب ليك. دوس «قالب جديد» أو عدّل أي قالب جاهز.'), 'nothing' => t('مفيش نتايج.'), 'edit' => t('تعديل'), 'del' => t('حذف'), 'delQ' => t('متأكد إنك عاوز تحذفه؟'), 'deleted' => t('اتحذف'), 'cancel' => t('إلغاء'), 'tplNeed' => t('اكتب اسم القالب ونصه.'), 'addAll' => t('ضيف المجموعة كلها'), 'newSet' => t('مجموعة جديدة'), 'added' => t('اتضافت ✓'), 'go' => t('تمام'), 'mine' => t('قوالبي'), 'saveTpl' => t('احفظ هذا النص قالبًا'), 'tplHint' => t('الخانات اللي بين [ ] املاها بنفسك.'), 'use' => t('استخدم'), 'tplName' => t('اسم القالب؟'), 'replaceQ' => t('هيتشال النص الحالي. تكمل؟'),
            'sdT' => t('النص على كل حساب'), 'sdH' => t('اكتب نصًّا خاصًّا لأي حساب، أو اتركه ليأخذ النص الأساسي.'), 'sdBase' => t('النص الأساسي'), 'sdOwn' => t('نص خاص'), 'sdSame' => t('يستخدم الأساسي'), 'sdReset' => t('ارجع إلى النص الأساسي'), 'sdFit' => t('اضبطه للمنصة'), 'sdDone' => t('تم'), 'sigAll' => t('الشركة: كل الحسابات'), 'sigFor' => t('التوقيع لـ'), 'fixT' => t('أصلح النص لكل منصة'), 'fixOk' => t('ضُبط النص، وعدد الحسابات: %s. راجعه في «النص على كل حساب».'), 'sdDiff' => t('الفرق عن النص الأساسي'), 'sigT' => t('التوقيع'), 'sigH' => t('سطر ثابت تضيفه بضغطة إلى آخر أي منشور، مثل رقم التواصل والموقع. «حفظ» يغيّره لكل الفريق، و«أضفه» يضيف ما في الخانة إلى هذا المنشور فقط.'), 'sigAdd' => t('أضفه إلى آخر النص'), 'sigIn' => t('التوقيع موجود في النص بالفعل.'), 'sigPh' => t('مثال: للتواصل 920000000 · example.com'), 'tagsT' => t('بنك الهاشتاجات'), 'noTags' => t('لسه مفيش مجموعات. احفظ مجموعة هاشتاجات بتستخدمها كتير.'), 'tagName' => t('اسم مجموعة الوسوم'), 'tagsHint' => t('احفظ كل مجموعة مرة واحدة واستخدمها بضغطة.'), 'tagNeed' => t('اكتب اسم وهاشتاج واحد على الأقل.'), 'save' => t('احفظ'), 'saved' => t('حُفظ ✓'),
            'pickAcc' => t('اختر الحسابات أولًا.'), 'empty' => t('اكتب النص أولًا.'), 'verDone' => t('اتعملت نسخة لـ %s حساب. راجعها في إعدادات كل حساب تحت.'), 'verSame' => t('النص مناسب لكل الحسابات المختارة كما هو.'), 'linkBio' => t('🔗 اللينك في البايو'),
            'cLong' => t('%s: النص %s حرف والحد %s'), 'cMedia' => t('إنستجرام وتيك توك يحتاجان صورة أو فيديو'), 'cTagsIg' => t('إنستجرام بيقبل 30 هاشتاج بس'), 'cTags' => t('%s هاشتاج كتير على فيسبوك/لينكدإن (الأحسن 3-5)'), 'cIgLink' => t('الروابط في إنستجرام غير قابلة للضغط'),
            'cBadLink' => t('يبدو أن الرابط غير صحيح: %s'), 'cCaps' => t('حروف كابيتال كتير ورا بعض'), 'cRepeat' => t('فيه حرف متكرر كتير'), 'cShort' => t('النص قصير أوي'), 'cVar' => t('فيه متغير زي {city} لسه ماتبدلش'), 'cFill' => t('فيه خانة [ ] لسه ماتملتش'), 'cOk' => t('جاهز للنشر'), 'cBlack' => t('هذا الموعد من الأوقات الممنوع فيها النشر'),
            'linkQ' => t('الرابط اللي عاوز تعمل منه منشور (مقال، منتج، صفحة):'), 'linking' => t('بنقرا الصفحة…'), 'imgAdded' => t('اتضافت صورة الصفحة للمنشور ✓'), 'noImg' => t('ارفع صورة أو اختر من المكتبة أولًا.'), 'capping' => t('بنشوف الصورة ونكتب…'),
            'brandT' => t('هوية الصورة'), 'brandHint' => t('بيتطبق على الصور اللي رفعتها من جهازك قبل النشر. الإعدادات بتتحفظ للمرة الجاية.'), 'logo' => t('اللوجو'), 'pos' => t('المكان'), 'wm' => t('علامة مائية (نص)'), 'frame' => t('إطار بلون الشركة'), 'apply' => t('طبّق على الصور'), 'applied' => t('اتطبقت على %s صورة ✓'),
            'posBR' => t('تحت يمين'), 'posBL' => t('تحت شمال'), 'posTR' => t('فوق يمين'), 'posTL' => t('فوق شمال'), 'size' => t('الحجم')], 'canAi' => can('ai.use') && (bool)ai_connection(), 'black' => json_decode((string)setting('ps_blackout_' . (int)ws('id'), '[]'), true) ?: []], ['csrf', 'ptags', 'sigs', 'sig', 'mine', 'tags', 'ver', 'black', 'canAi']) /* القوالب والنصوص في ملف محفوظ، وبيانات الشركة في الصفحة */ ?>
    <script src="assets/compose-tools.js?v=<?= asset_v('assets/compose-tools.js') ?>"></script>
    <script<?= csp_nz() ?>>
      (function () {
        function sync() {
          var any = false;
          document.querySelectorAll('.acc').forEach(function (c) {
            var p = document.querySelector('.panel[data-acc="' + c.value + '"]');
            if (p) p.classList.toggle('hidden', !c.checked);
            if (c.checked) any = true;
          });
          document.getElementById('noPanels').classList.toggle('hidden', any);
          var m = document.querySelector('.mode:checked');
          document.getElementById('whenBox').classList.toggle('hidden', !m || m.value !== 'schedule');
        }
        document.querySelectorAll('.acc,.mode').forEach(function (el) { el.addEventListener('change', sync); });
        sync();
      })();
    </script>
    <?php
});
