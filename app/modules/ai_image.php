<?php
/**
 * توليد الصور بـ OpenAI (موديل GPT للصور). لو OpenAI مربوط بيبقى هو مولّد الصور في المنصة كلها،
 * و Higgsfield بيفضل للفيديو بس. الصور بتتحفظ في نفس مكتبة الشركة (uploads/ai) زي ما كانت.
 */

/** اتصال OpenAI (من صفحة التكاملات) لو مربوط */
function img_openai_conn(): ?array
{
    $c = function_exists('connector') ? connector('openai') : null;
    return $c && (string)($c['credentials']['api_key'] ?? '') !== '' ? $c : null;
}

/** موديل الصور (قابل للتغيير من الإعدادات لو OpenAI نزّل موديل أحدث) */
function img_openai_model(): string { $m = trim((string)setting('img_openai_model', '')); return $m !== '' && preg_match('/^[\w.\-]+$/', $m) ? $m : 'gpt-image-1'; }
function img_openai_quality(): string { $q = (string)setting('img_openai_quality', 'medium'); return in_array($q, ['low', 'medium', 'high'], true) ? $q : 'medium'; }

/** المقاس من النسبة: مربع، طولي (بوست/ستوري)، عرضي */
function img_openai_size(string $aspect): string
{
    return in_array($aspect, ['4:5', '9:16', '2:3', '3:4'], true) ? '1024x1536' : (in_array($aspect, ['16:9', '3:2', '4:3'], true) ? '1536x1024' : '1024x1024');
}

/** تكلفة تقريبية للصورة الواحدة بالدولار (للتسجيل في استهلاك الذكاء الاصطناعي) */
function img_openai_cost(string $quality, string $size): float
{
    $sq = ['low' => 0.011, 'medium' => 0.042, 'high' => 0.167]; $rect = ['low' => 0.016, 'medium' => 0.063, 'high' => 0.25];
    return ($size === '1024x1024' ? $sq : $rect)[$quality] ?? 0.042;
}

/** يقص الصورة من المنتصف إلى النسبة المطلوبة. الفرق الأقل من 1% يُترك، وما تعذّر فتحه يعود كما هو */
function img_crop_ratio(string $bytes, int $rw, int $rh): string
{
    $sz = @getimagesizefromstring($bytes); if (!$sz || $rw < 1 || $rh < 1) return $bytes; [$w, $h] = $sz; $r = $rw / $rh; if (abs($w / $h / $r - 1) < 0.01) return $bytes;
    $nw = $w / $h > $r ? (int)round($h * $r) : $w; $nh = $w / $h > $r ? $h : (int)round($w / $r); $im = @imagecreatefromstring($bytes); if (!$im) return $bytes;
    $c = imagecrop($im, ['x' => intdiv($w - $nw, 2), 'y' => intdiv($h - $nh, 2), 'width' => $nw, 'height' => $nh]); imagedestroy($im); if (!$c) return $bytes;
    imagesavealpha($c, true); ob_start(); imagepng($c, null, 6); $o = (string)ob_get_clean(); imagedestroy($c); return $o !== '' ? $o : $bytes;
}

/** رمز الخطأ بعد رده إلى معناه: نفاد الرصيد عند OpenAI يصل برمز 429 أو 400، ونعامله 402 */
function img_openai_code(int $http, $j): int { return in_array((string)($j['error']['code'] ?? ''), ['insufficient_quota', 'billing_hard_limit_reached'], true) ? 402 : $http; }

/** حفظ صورة (بايتات) في مكتبة الشركة بنفس صيغة الأسماء */
function img_lib_save_bytes(int $wid, string $bytes, string $prompt, bool $trim = true): ?string
{
    $dir = hf_lib_dir($wid); if (!is_dir($dir)) @mkdir($dir, 0750, true);
    if ($trim && empty($GLOBALS['img_no_trim']) && function_exists('img_trim_bands')) $bytes = img_trim_bands($bytes); // تصميمات بهوامش غامقة (خطة المحتوى) مايتقصّش منها
    if (!empty($GLOBALS['img_crop'])) $bytes = img_crop_ratio($bytes, (int)$GLOBALS['img_crop'][0], (int)$GLOBALS['img_crop'][1]);
    $tmp = tempnam(sys_get_temp_dir(), 'oa'); file_put_contents($tmp, $bytes); $mime = (string)mime_content_type($tmp);
    $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext || filesize($tmp) > 25 * 1048576) { @unlink($tmp); return null; }
    $name = gmdate('Ymd-His') . '-' . substr(md5($prompt . microtime(true) . random_int(0, PHP_INT_MAX)), 0, 10) . '.' . $ext;
    rename($tmp, $dir . '/' . $name); @chmod($dir . '/' . $name, 0640);
    @file_put_contents($dir . '/' . $name . '.json', json_encode(['src' => '', 't' => time(), 'provider' => 'openai']));
    if (function_exists('media_sync_ai')) { try { media_sync_ai($wid); } catch (Throwable $e) {} }
    return $name;
}

/** اسم الصورة المرجعية كما يراه المزوّد: لا اسم ملفنا ولا مساره */
function img_ref_name(string $f): string { return 'ref.' . (['image/jpeg' => 'jpg', 'image/webp' => 'webp'][(string)mime_content_type($f)] ?? 'png'); }
/** معرّفات الحساب والطلب والروابط والمفاتيح لا تظهر في نص محفوظ أو معروض */
function ai_ids_out(string $s): string { return trim((string)preg_replace(['~https?://\S+~i', '~\b(org|proj|req|user|acct|key|gen|sk|pk)[-_][\w-]{6,}~i', '~[ \t]{2,}~u'], ['', '', ' '], $s)); }
/** خطأ المزوّد كما يراه العضو: بلا مفاتيح ولا روابط ولا معرّف الحساب. الأصل في سجل الخادم */
function ai_err_text(Throwable $e): string
{
    $m = media_err($e); $m = trim((string)preg_replace(['~\b(org|proj|req|user|acct|key|gen)[-_][\w-]{6,}~i', '~[\w.+-]+@[\w-]+\.[\w.]+~', '~\s{2,}~u'], ['', '', ' '], $m)); return $m !== '' ? $m : t('حدث خطأ، حاول مرة أخرى.');
}

/** يولّد صورة أو أكتر ويرجع أسماءها في المكتبة. بيرمي استثناء برسالة واضحة لو فشل */
function img_openai_generate(string $prompt, string $aspect = '1:1', int $n = 1, array $refs = [], string $quality = ''): array
{
    $c = img_openai_conn(); if (!$c) throw new RuntimeException(t('اربط OpenAI أولًا من صفحة التكاملات.'), 422);
    $wid = (int)ws('id'); if (function_exists('ai_budget_guard')) ai_budget_guard($wid);
    $model = img_openai_model(); $size = img_openai_size($aspect); $q = in_array($quality, ['low', 'medium', 'high'], true) ? $quality : img_openai_quality(); $n = max(1, min(4, $n));
    @set_time_limit(180);
    $refs = array_map('media_ref_copy', array_slice(array_values(array_filter($refs, 'is_file')), 0, 4));
    if ($refs) {
        // صور مرجعية (منتج، لوجو، شخص): endpoint التعديل بياخد لحد كام صورة ويبني عليها
        $post = ['model' => $model, 'prompt' => mb_substr($prompt, 0, 30000), 'size' => $size, 'quality' => $q, 'n' => (string)$n];
        foreach ($refs as $i => $f) $post['image[' . $i . ']'] = new CURLFile($f, (string)(mime_content_type($f) ?: 'image/png'), img_ref_name($f));
        $ch = net_curl_init(ai_base('openai') . '/images/edits');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 170, CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $c['credentials']['api_key']], CURLOPT_POSTFIELDS => $post]);
    } else {
    $ch = net_curl_init(ai_base('openai') . '/images/generations');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 170, CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $c['credentials']['api_key']],
        CURLOPT_POSTFIELDS => json_encode(['model' => $model, 'prompt' => mb_substr($prompt, 0, 30000), 'size' => $size, 'quality' => $q, 'n' => $n], JSON_UNESCAPED_UNICODE)]);
    }
    $raw = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $cerr = curl_error($ch); curl_close($ch);
    $j = json_decode($raw, true);
    if ($raw === '' && $cerr !== '') throw new RuntimeException(net_friendly('OpenAI', (string)$cerr));
    if ($code >= 400 || !is_array($j)) {
        $msg = (string)($j['error']['message'] ?? ('HTTP ' . $code)); $codeS = (string)($j['error']['code'] ?? '');
        if ($codeS === 'moderation_blocked' || stripos($msg, 'safety') !== false) throw new RuntimeException(t('رفض OpenAI الوصف لأنه مخالف لسياسة المحتوى. جرّب وصفًا مختلفًا.'));
        if ($code === 401) throw new RuntimeException(t('مفتاح OpenAI غير صحيح.'), 401);
        if (stripos($msg, 'verif') !== false) throw new RuntimeException(t('OpenAI يطلب توثيق المؤسسة (Organization verification) لاستخدام موديل الصور. وثّقها من حسابك على OpenAI ثم جرّب مرة أخرى.'));
        throw new RuntimeException('OpenAI: ' . mb_substr($msg, 0, 300), img_openai_code($code, $j));
    }
    $names = [];
    foreach ((array)($j['data'] ?? []) as $d) {
        $bytes = !empty($d['b64_json']) ? base64_decode((string)$d['b64_json'], true) : null;
        if ($bytes === null && !empty($d['url'])) { $r = safe_fetch((string)$d['url'], ['max' => 25 * 1048576]); $bytes = empty($r['err']) ? (string)$r['body'] : null; }
        if ($bytes) { $nm = img_lib_save_bytes($wid, $bytes, $prompt); if ($nm) $names[] = $nm; }
    }
    if (function_exists('ai_log_usage')) { try { ai_log_usage($wid, 'image', 'openai', $model, ['cost' => round(img_openai_cost($q, $size) * max(1, count($names)), 4), 'prompt_tokens' => 0, 'completion_tokens' => 0]); } catch (Throwable $e) {} } // رد ناجح محسوب على الحساب ولو لم تصلح صورته
    if (!$names) throw new RuntimeException(t('لم يرجع OpenAI صورة. جرّب مرة أخرى.'));
    return $names;
}


/** إزالة خلفية صورة بالذكاء الاصطناعي (OpenAI بخلفية شفافة). بيرجع اسم ملف PNG في المكتبة */
function img_remove_bg(string $file): string
{
    $c = img_openai_conn(); if (!$c) throw new RuntimeException(t('إزالة الخلفية بالذكاء الاصطناعي تحتاج ربط OpenAI من صفحة التكاملات. جرّب «إزالة سريعة» للخلفيات السادة.'));
    $wid = (int)ws('id'); if (function_exists('ai_budget_guard')) ai_budget_guard($wid);
    $model = img_openai_model(); $q = img_openai_quality(); @set_time_limit(180);
    $post = ['model' => $model, 'prompt' => 'Remove the background completely and make it fully transparent. Keep the main subject exactly as it is: same shape, colors, details, text and proportions. Do not add anything, do not redraw, do not crop the subject.',
        'background' => 'transparent', 'output_format' => 'png', 'quality' => $q, 'size' => 'auto', 'n' => '1', 'image[0]' => new CURLFile($file, (string)(mime_content_type($file) ?: 'image/png'), 'image.png')];
    $ch = net_curl_init(ai_base('openai') . '/images/edits');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 170, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $c['credentials']['api_key']], CURLOPT_POSTFIELDS => $post]);
    $raw = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $cerr = curl_error($ch); curl_close($ch); $j = json_decode($raw, true);
    if ($raw === '' && $cerr !== '') throw new RuntimeException(net_friendly('OpenAI', (string)$cerr));
    if ($code >= 400 || !is_array($j)) { $msg = (string)($j['error']['message'] ?? ('HTTP ' . $code)); if ($code === 401) throw new RuntimeException(t('مفتاح OpenAI غير صحيح.')); throw new RuntimeException('OpenAI: ' . mb_substr($msg, 0, 300)); }
    $b64 = (string)($j['data'][0]['b64_json'] ?? ''); $bytes = $b64 !== '' ? base64_decode($b64, true) : false;
    if (!$bytes) throw new RuntimeException(t('لم يرجع OpenAI صورة. جرّب مرة أخرى.'));
    $nm = img_lib_save_bytes($wid, $bytes, 'background removed', false); if (!$nm) throw new RuntimeException(t('تعذر حفظ الصورة.'));
    if (function_exists('ai_log_usage')) { try { ai_log_usage($wid, 'image', 'openai', $model, ['cost' => round(img_openai_cost($q, '1024x1024'), 4), 'prompt_tokens' => 0, 'completion_tokens' => 0]); } catch (Throwable $e) {} }
    return $nm;
}

/* ---------- OpenRouter: موديلات بتطلّع صور (Gemini Image، GPT Image ...) بنفس مفتاح OpenRouter ---------- */

function img_or_conn(): ?array
{
    $c = function_exists('connector') ? connector('openrouter') : null;
    return $c && (string)($c['credentials']['api_key'] ?? '') !== '' ? $c : null;
}

/** موديلات OpenRouter اللي بتطلّع صور (من قايمة الموديلات، متخزنة 6 ساعات) */
function img_or_models(array $c): array
{
    if (defined('DEMO_MODE') && DEMO_MODE) return [['id' => 'demo/simulated-image', 'name' => 'Demo image model (محاكاة)', 'img_in' => true, 'usd' => 0.0]];
    $file = UPLOADS_DIR . '/cache/openrouter_img_models2_' . substr(sha1((string)$c['credentials']['api_key']), 0, 12) . '.json';
    if (is_file($file) && filemtime($file) > time() - 21600) { $j = json_decode((string)file_get_contents($file), true); if (is_array($j) && $j) return $j; }
    if (is_file($file . '.f') && filemtime($file . '.f') > time() - 60) return []; // فشل قبل أقل من دقيقة
    $ch = net_curl_init(ai_base('openrouter') . '/models');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $c['credentials']['api_key']]]);
    $j = json_decode((string)curl_exec($ch), true); curl_close($ch);
    $out = [];
    foreach ((array)($j['data'] ?? []) as $m) if (in_array('image', (array)($m['architecture']['output_modalities'] ?? []), true) && strpos((string)$m['id'], 'openrouter/') !== 0) $out[] = ['id' => (string)$m['id'], 'name' => (string)($m['name'] ?? $m['id']), 'img_in' => in_array('image', (array)($m['architecture']['input_modalities'] ?? []), true), 'usd' => img_or_price((array)($m['pricing'] ?? []))];
    @mkdir(dirname($file), 0750, true); if ($out) @file_put_contents($file, json_encode($out)); else @touch($file . '.f');
    return $out;
}

/** الموديل المختار: من الإعدادات لو متحدد، وإلا الأشهر للصور */
function img_or_model(array $c): string
{
    $set = trim((string)setting('img_or_model_' . (int)ws('id'), ''));
    $list = img_or_models($c); $ids = array_column($list, 'id');
    if ($set !== '' && in_array($set, $ids, true)) return $set;
    foreach (['google/gemini-nano-banana-3', 'google/gemini-3-pro-image', 'openai/gpt-5.4-image-2', 'google/gemini-3-pro-image-preview', 'google/gemini-nano-banana-2.1', 'google/gemini-3.1-flash-image', 'openai/gpt-5-image', 'google/gemini-2.5-flash-image'] as $pref) if (in_array($pref, $ids, true)) return $pref;
    return $ids[0] ?? '';
}

/** يولّد صورة عبر OpenRouter (chat/completions + modalities) ويحفظها في المكتبة */
function img_or_generate(string $prompt, string $aspect = '1:1', array $refs = []): array
{
    $c = img_or_conn(); if (!$c) throw new RuntimeException(t('اربط OpenRouter أو OpenAI أولًا من صفحة التكاملات.'), 422);
    $wid = (int)ws('id'); if (function_exists('ai_budget_guard')) ai_budget_guard($wid);
    $model = img_or_model($c); if ($model === '') throw new RuntimeException(t('لا يوجد موديل صور متاح على حساب OpenRouter.'));
    $parts = [['type' => 'text', 'text' => mb_substr($prompt, 0, 30000) . "\n\nAspect ratio: {$aspect}."]];
    foreach (array_map('media_ref_copy', array_slice(array_values(array_filter($refs, 'is_file')), 0, 4)) as $f) { $mime = (string)(mime_content_type($f) ?: 'image/png'); $parts[] = ['type' => 'image_url', 'image_url' => ['url' => 'data:' . $mime . ';base64,' . base64_encode((string)file_get_contents($f))]]; }
    @set_time_limit(180);
    $hdr = ['Content-Type: application/json', 'Authorization: Bearer ' . $c['credentials']['api_key'], 'HTTP-Referer: ' . (function_exists('base_url') ? base_url() : 'https://localhost'), 'X-Title: ' . (string)setting('site_name', 'Panel')];
    if (!$refs) {
        $ch = net_curl_init(ai_base('openrouter') . '/images');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 170, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_HTTPHEADER => $hdr,
            CURLOPT_POSTFIELDS => json_encode(['model' => $model, 'prompt' => mb_substr($prompt, 0, 30000), 'aspect_ratio' => $aspect, 'n' => 1, 'output_format' => 'png'], JSON_UNESCAPED_UNICODE)]);
        $raw = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); $j = json_decode($raw, true); $names = [];
        if ($code < 400 && is_array($j)) foreach ((array)($j['data'] ?? []) as $d) { $bytes = !empty($d['b64_json']) ? base64_decode((string)$d['b64_json'], true) : null; if ($bytes) { $nm = img_lib_save_bytes($wid, $bytes, $prompt); if ($nm) $names[] = $nm; } }
        if (($names || ($code < 400 && isset($j['usage']['cost']))) && function_exists('ai_log_usage')) { try { ai_log_usage($wid, 'image', 'openrouter', $model, ['cost' => (isset($j['usage']['cost']) ? (float)$j['usage']['cost'] : null), 'prompt_tokens' => 0, 'completion_tokens' => 0]); } catch (Throwable $e) {} }
        if ($names) return $names;
        if ($code < 400 && (float)($j['usage']['cost'] ?? 0) > 0) throw new RuntimeException(t('لم يرجع الموديل صورة (%s). جرّب مرة أخرى أو موديلًا آخر.', $model)); // دُفع ثمنه: لا نطلب ثانية من أنفسنا
        if ($code >= 400 && $code !== 404 && $code !== 405 && isset($j['error']['message'])) throw new RuntimeException('OpenRouter: ' . mb_substr((string)$j['error']['message'], 0, 300), $code);
    }
    $ch = net_curl_init(ai_base('openrouter') . '/chat/completions');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 170, CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $c['credentials']['api_key'], 'HTTP-Referer: ' . (function_exists('base_url') ? base_url() : 'https://localhost'), 'X-Title: ' . (string)setting('site_name', 'Panel')],
        CURLOPT_POSTFIELDS => json_encode(['model' => $model, 'modalities' => ['image', 'text'], 'messages' => [['role' => 'user', 'content' => $parts]], 'image_config' => ['aspect_ratio' => $aspect]], JSON_UNESCAPED_UNICODE)]);
    $raw = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $cerr = curl_error($ch); curl_close($ch);
    if ($raw === '' && $cerr !== '') throw new RuntimeException(net_friendly('OpenRouter', (string)$cerr));
    $j = json_decode($raw, true);
    if ($code >= 400 || !is_array($j) || isset($j['error'])) throw new RuntimeException('OpenRouter: ' . mb_substr((string)($j['error']['message'] ?? ('HTTP ' . $code)), 0, 300), $code >= 400 ? $code : (int)($j['error']['code'] ?? 0));
    $names = [];
    foreach ((array)($j['choices'][0]['message']['images'] ?? []) as $im) {
        $u = (string)($im['image_url']['url'] ?? ''); $bytes = null;
        if (preg_match('~^data:image/[a-z+]+;base64,(.+)$~s', $u, $m)) $bytes = base64_decode($m[1], true);
        elseif (preg_match('~^https://~', $u)) { $r = safe_fetch($u, ['max' => 25 * 1048576]); $bytes = empty($r['err']) ? (string)$r['body'] : null; }
        if ($bytes) { $nm = img_lib_save_bytes($wid, $bytes, $prompt); if ($nm) $names[] = $nm; }
    }
    if (function_exists('ai_log_usage') && ($names || isset($j['usage']))) { try { ai_log_usage($wid, 'image', 'openrouter', $model, ['cost' => (isset($j['usage']['cost']) ? (float)$j['usage']['cost'] : null), 'prompt_tokens' => (int)($j['usage']['prompt_tokens'] ?? 0), 'completion_tokens' => (int)($j['usage']['completion_tokens'] ?? 0)]); } catch (Throwable $e) {} }
    if (!$names) throw new RuntimeException(t('لم يرجع الموديل صورة (%s). جرّب مرة أخرى أو موديلًا آخر.', $model));
    return $names;
}

/** أي مزوّد صور متاح؟ OpenAI أولًا (أدق في الكتابة على الصور)، وإلا OpenRouter */
function img_provider(): string { return img_openai_conn() ? 'openai' : (img_or_conn() ? 'openrouter' : ''); }


/** توليد صورة بأي مزوّد متاح (OpenAI أو OpenRouter) */
function img_generate(string $prompt, string $aspect = '1:1', int $n = 1, array $refs = [], string $quality = ''): array
{
    if (img_provider() === 'openai') return img_openai_generate($prompt, $aspect, $n, $refs, $quality);
    $out = []; for ($i = 0; $i < max(1, min(2, $n)); $i++) $out = array_merge($out, img_or_generate($prompt, $aspect, $refs));
    return $out;
}

/**
 * توليد عدة صور بالتوازي على OpenAI (curl_multi) - صورة واحدة لكل عنصر.
 * $jobs: [ ['prompt'=>..., 'refs'=>[ملفات]], ... ]
 * بيرجّع مصفوفة بنفس الترتيب: كل عنصر ['names'=>[...]] أو ['error'=>'...'].
 * للاستخدام في توليد خطط المحتوى الكبيرة. يتطلب مزوّد openai.
 */
function img_openai_batch(array $jobs, string $aspect = '4:5', string $quality = '', ?callable $on = null): array
{
    $c = img_openai_conn(); if (!$c) throw new RuntimeException(t('اربط OpenAI أولًا من صفحة التكاملات.'), 422);
    $wid = (int)ws('id'); if (function_exists('ai_budget_guard')) ai_budget_guard($wid);
    $model = img_openai_model(); $size = img_openai_size($aspect); $q = in_array($quality, ['low', 'medium', 'high'], true) ? $quality : img_openai_quality();
    $key = (string)$c['credentials']['api_key'];
    $mh = curl_multi_init(); $handles = [];
    foreach ($jobs as $i => $job) {
        $prompt = mb_substr((string)($job['prompt'] ?? ''), 0, 30000);
        $refs = array_map('media_ref_copy', array_slice(array_values(array_filter((array)($job['refs'] ?? []), 'is_file')), 0, 4));
        $ch = net_curl_init();
        if ($refs) {
            $post = ['model' => $model, 'prompt' => $prompt, 'size' => $size, 'quality' => $q, 'n' => '1'];
            foreach ($refs as $k => $f) $post['image[' . $k . ']'] = new CURLFile($f, (string)(mime_content_type($f) ?: 'image/png'), img_ref_name($f));
            curl_setopt_array($ch, [CURLOPT_URL => ai_base('openai') . '/images/edits', CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 170, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key], CURLOPT_POSTFIELDS => $post]);
        } else {
            curl_setopt_array($ch, [CURLOPT_URL => ai_base('openai') . '/images/generations', CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 170, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $key], CURLOPT_POSTFIELDS => json_encode(['model' => $model, 'prompt' => $prompt, 'size' => $size, 'quality' => $q, 'n' => 1], JSON_UNESCAPED_UNICODE)]);
        }
        $handles[$i] = $ch; curl_multi_add_handle($mh, $ch);
    }
    $out = []; // كل رد يُعالج ويُسلّم إلى $on لحظة وصوله، لا بعد أبطئها
    $one = function ($i, $ch) use (&$out, $mh, $jobs, $wid, $model, $q, $size, $on) {
        $raw = (string)curl_multi_getcontent($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $cerr = curl_error($ch);
        curl_multi_remove_handle($mh, $ch); curl_close($ch);
        $j = json_decode($raw, true);
        if (($raw === '' && $cerr !== '') || $code >= 400 || !is_array($j)) {
            $msg = is_array($j) ? (string)($j['error']['message'] ?? ('HTTP ' . $code)) : ($cerr !== '' ? net_friendly('OpenAI', $cerr) : ('HTTP ' . $code));
            $out[$i] = ['error' => mb_substr('OpenAI: ' . $msg, 0, 300), 'code' => img_openai_code($code, $j)]; return;
        }
        $prompt = (string)($jobs[$i]['prompt'] ?? '');
        $names = [];
        foreach ((array)($j['data'] ?? []) as $d) {
            $bytes = !empty($d['b64_json']) ? base64_decode((string)$d['b64_json'], true) : null;
            if ($bytes === null && !empty($d['url'])) { $rr = safe_fetch((string)$d['url'], ['max' => 25 * 1048576]); $bytes = empty($rr['err']) ? (string)$rr['body'] : null; }
            if ($bytes) { $nm = img_lib_save_bytes($wid, $bytes, $prompt); if ($nm) $names[] = $nm; }
        }
        if ($names) { $out[$i] = ['names' => $names]; if (function_exists('ai_log_usage')) { try { ai_log_usage($wid, 'image', 'openai', $model, ['cost' => round(img_openai_cost($q, $size) * count($names), 4), 'prompt_tokens' => 0, 'completion_tokens' => 0]); } catch (Throwable $e) {} } }
        else $out[$i] = ['error' => t('لم يرجع OpenAI صورة.')];
        if ($on) $on($i, $out[$i]);
    };
    $run = null; $left = $handles;
    do { curl_multi_exec($mh, $run);
        while ($m = curl_multi_info_read($mh)) { $i = array_search($m['handle'], $left, true); if ($i === false) continue; $h = $left[$i]; unset($left[$i]); $one($i, $h); }
        if ($run > 0) curl_multi_select($mh, 1.0);
    } while ($run > 0);
    foreach ($left as $i => $h) $one($i, $h);
    curl_multi_close($mh);
    return $out;
}

/* ---------- فيديو OpenRouter: غير متزامن (طلب ← متابعة ← تنزيل) ---------- */

function vid_or_models(array $c): array
{
    if (defined('DEMO_MODE') && DEMO_MODE) return [['id' => 'demo/simulated-video', 'name' => 'Demo video model (محاكاة)', 'durations' => [5, 10], 'ratios' => ['16:9', '9:16', '1:1'], 'usd_s' => 0.0, 'res' => []]];
    $file = UPLOADS_DIR . '/cache/openrouter_vid_models3_' . substr(sha1((string)$c['credentials']['api_key']), 0, 12) . '.json';
    if (is_file($file) && filemtime($file) > time() - 21600) { $j = json_decode((string)file_get_contents($file), true); if (is_array($j) && $j) return $j; }
    if (is_file($file . '.f') && filemtime($file . '.f') > time() - 60) return [];
    $ch = net_curl_init(ai_base('openrouter') . '/videos/models');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $c['credentials']['api_key']]]);
    $j = json_decode((string)curl_exec($ch), true); curl_close($ch);
    $out = [];
    foreach ((array)($j['data'] ?? []) as $m) if (!empty($m['id'])) $out[] = ['id' => (string)$m['id'], 'name' => (string)($m['name'] ?? $m['id']), 'durations' => array_values(array_filter(array_map('intval', (array)($m['supported_durations'] ?? [])), function ($d) { return $d > 0; })), 'ratios' => array_values((array)($m['supported_aspect_ratios'] ?? [])), 'usd_s' => vid_or_price((array)($m['pricing_skus'] ?? $m['pricing'] ?? [])), 'res' => vid_or_res_prices((array)($m['pricing_skus'] ?? $m['pricing'] ?? []), (array)($m['supported_resolutions'] ?? []))];
    @mkdir(dirname($file), 0750, true); if ($out) @file_put_contents($file, json_encode($out)); else @touch($file . '.f');
    return $out;
}

function vid_or_model(array $c): string
{
    $set = trim((string)setting('vid_or_model_' . (int)ws('id'), '')); $ids = array_column(vid_or_models($c), 'id');
    if ($set !== '' && in_array($set, $ids, true)) return $set;
    foreach (['bytedance/seedance-2.5', 'kwaivgi/kling-v3.0-pro', 'minimax/hailuo-3-max', 'alibaba/wan-3.0-prime', 'runway/gen-4.5', 'google/veo-3.1', 'bytedance/seedance-2.0'] as $pref) if (in_array($pref, $ids, true)) return $pref;
    return $ids[0] ?? '';
}

/** مين يولّد الفيديو: OpenRouter لو المالك اختار له موديل (أو مفيش Higgsfield)، وإلا Higgsfield */
function vid_provider(): string
{
    $or = img_or_conn(); $hf = function_exists('connector') ? connector('higgsfield') : null;
    if ($or && (trim((string)setting('vid_or_model_' . (int)ws('id'), '')) !== '' || !$hf)) { try { if (vid_or_model($or) !== '') return 'openrouter'; } catch (Throwable $e) {} }
    return $hf ? 'higgsfield' : '';
}

function vid_or_req(array $c, string $method, string $path, ?array $body = null, bool $raw = false)
{
    $ch = net_curl_init(ai_base('openrouter') . $path);
    $h = ['Authorization: Bearer ' . $c['credentials']['api_key']]; if ($body !== null) { $h[] = 'Content-Type: application/json'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE)); }
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => $raw ? 170 : 40, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_HTTPHEADER => $h, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3]);
    $out = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($raw) { if ($code >= 400 || $out === '') throw new RuntimeException('OpenRouter: HTTP ' . $code); return $out; }
    $j = json_decode($out, true); if ($code >= 400 || !is_array($j)) throw new RuntimeException('OpenRouter: ' . mb_substr((string)($j['error']['message'] ?? ('HTTP ' . $code)), 0, 300));
    return $j;
}

/** يبدأ توليد فيديو ويرجع رقم المهمة */
function vid_or_start(string $prompt, string $aspect = '9:16', int $duration = 0): string
{
    $c = img_or_conn(); if (!$c) throw new RuntimeException(t('اربط OpenRouter أولًا من صفحة التكاملات.'), 422);
    $wid = (int)ws('id'); if (function_exists('ai_budget_guard')) ai_budget_guard($wid);
    $model = vid_or_model($c); if ($model === '') throw new RuntimeException(t('لا يوجد موديل فيديو متاح على حساب OpenRouter.'));
    $body = ['model' => $model, 'prompt' => mb_substr($prompt, 0, 4000), 'aspect_ratio' => $aspect];
    $res = trim((string)setting('vid_or_res_' . (int)ws('id'), ''));
    $info = array_values(array_filter(vid_or_models($c), function ($m) use ($model) { return $m['id'] === $model; }))[0] ?? [];
    if (!empty($info['ratios']) && !in_array($aspect, $info['ratios'], true)) unset($body['aspect_ratio']);
    if ($res !== '' && isset($info['res'][$res])) $body['resolution'] = $res;
    if ($duration > 0 && (empty($info['durations']) || in_array($duration, $info['durations'], true))) $body['duration'] = $duration;
    $r = vid_or_req($c, 'POST', '/videos', $body); $id = (string)($r['id'] ?? '');
    if ($id === '' || !preg_match('/^[\w-]{4,100}$/', $id)) throw new RuntimeException(t('لم يرجع OpenRouter رقم المهمة.'));
    return $id;
}

/** حالة المهمة: ['status' => pending|in_progress|completed|failed, 'names' => [...]] وبيحفظ الفيديو في المكتبة لما يخلص */
function vid_or_poll(string $id): array
{
    $c = img_or_conn(); if (!$c) throw new RuntimeException(t('اربط OpenRouter أولًا من صفحة التكاملات.'), 422);
    $r = vid_or_req($c, 'GET', '/videos/' . rawurlencode($id)); $st = (string)($r['status'] ?? 'pending');
    if ($st !== 'completed') return ['status' => in_array($st, ['failed', 'cancelled', 'expired'], true) ? 'failed' : $st, 'error' => (string)($r['error'] ?? '')];
    $wid = (int)ws('id'); $names = []; $soft = false; $dir = hf_lib_dir($wid); if (!is_dir($dir)) @mkdir($dir, 0750, true);
    // اكتمل، إذن دُفع: التكلفة تُسجل مرة واحدة لكل فيديو، نُزّل أو لا
    $paid = $dir . '/.paid_' . md5($id); $first = @fopen($paid, 'x');
    if ($first || !is_file($paid)) { if ($first) fclose($first); if (function_exists('ai_log_usage')) { try { ai_log_usage($wid, 'video', 'openrouter', vid_or_model($c), ['cost' => (isset($r['usage']['cost']) ? (float)$r['usage']['cost'] : null), 'prompt_tokens' => 0, 'completion_tokens' => 0]); } catch (Throwable $e) {} } }
    foreach (array_slice((array)($r['unsigned_urls'] ?? $r['urls'] ?? []), 0, 2) as $i => $u) {
        $path = parse_url((string)$u, PHP_URL_PATH) . (($q = parse_url((string)$u, PHP_URL_QUERY)) ? '?' . $q : '');
        $bytes = null;
        if (strpos((string)$u, 'openrouter.ai/') !== false || strpos((string)$u, '/videos/') !== false) { try { $bytes = vid_or_req($c, 'GET', preg_replace('~^.*?/videos/~', '/videos/', $path), null, true); } catch (Throwable $e) { $soft = true; error_log('video download: ' . $e->getMessage()); } }
        if (!$bytes) continue;
        $nm = gmdate('Ymd-His') . '-' . substr(md5($id . $i . microtime(true)), 0, 10) . '.mp4';
        file_put_contents($dir . '/' . $nm, $bytes); @chmod($dir . '/' . $nm, 0640);
        @file_put_contents($dir . '/' . $nm . '.json', json_encode(['src' => '', 't' => time(), 'provider' => 'openrouter']));
        $names[] = $nm;
    }
    if (function_exists('media_sync_ai')) { try { media_sync_ai($wid); } catch (Throwable $e) {} }
    // تعذّر التنزيل مؤقتًا: الفيديو مدفوع، فنعيد المحاولة ربع ساعة قبل أن نعلن الفشل
    if (!$names && $soft && (int)@filemtime($paid) > time() - 900) return ['status' => 'in_progress'];
    return ['status' => $names ? 'completed' : 'failed', 'names' => $names, 'error' => $names ? '' : t('اكتمل الفيديو لكن تعذّر تنزيله.')];
}

/** سعر تقريبي للصورة الواحدة بالدولار: توكنز الصورة الناتجة (~1290 توكن للصورة 1024) أو سعر ثابت للصورة */
function img_or_price(array $p): ?float
{
    if (isset($p['image_output']) && (float)$p['image_output'] > 0) return round((float)$p['image_output'] * 1290, 4);
    if (isset($p['image']) && (float)$p['image'] > 0.001) return round((float)$p['image'], 4);
    return null;
}

/** سعر تقريبي للثانية بالدولار عند 720p (المنصة بتعلن الأسعار بأشكال مختلفة حسب الموديل) */
function vid_or_price(array $p): ?float
{
    $pick = function (array $keys) use ($p) { foreach ($keys as $k) if (isset($p[$k]) && (float)$p[$k] > 0) return (float)$p[$k]; return null; };
    if (($v = $pick(['duration_seconds_720p', 'duration_seconds_with_audio_720p', 'duration_seconds_768p', 'duration_seconds', 'duration_seconds_with_audio', 'duration_seconds_1080p'])) !== null) return round($v, 4);
    if (($v = $pick(['cents_per_video_output_second_720p', 'cents_per_video_output_second_768p', 'cents_per_video_output_second', 'cents_per_video_output_second_1080p', 'cents_per_video_output_second_480p'])) !== null) return round($v / 100, 4);
    // بالتوكنز: 1280×720 × 24 فريم ÷ 1024 ≈ 21,600 توكن للثانية
    if (($v = $pick(['video_tokens', 'video_tokens_without_audio'])) !== null) return round($v * 21600, 4);
    foreach ($p as $k => $v) if (preg_match('/second/', $k) && !preg_match('/long|reference|input/', $k) && (float)$v > 0) return round(strpos($k, 'cents') !== false ? (float)$v / 100 : (float)$v, 4);
    return null;
}

/** سعر الثانية لكل جودة يدعمها الموديل: ['480p' => 0.05, '720p' => 0.1, ...] (null لو مش معروف) */
function vid_or_res_prices(array $p, array $resList): array
{
    $px = ['360p' => [640, 360], '480p' => [854, 480], '720p' => [1280, 720], '768p' => [1366, 768], '1080p' => [1920, 1080], '1K' => [1024, 1024], '2K' => [2560, 1440], '4K' => [3840, 2160], '4k' => [3840, 2160]];
    $out = [];
    foreach ($resList as $r) {
        $r = (string)$r; $lk = strtolower($r); $v = null;
        foreach (['duration_seconds_' . $lk, 'duration_seconds_with_audio_' . $lk] as $k) if ($v === null && isset($p[$k]) && (float)$p[$k] > 0) $v = (float)$p[$k];
        if ($v === null && isset($p['cents_per_video_output_second_' . $lk]) && (float)$p['cents_per_video_output_second_' . $lk] > 0) $v = (float)$p['cents_per_video_output_second_' . $lk] / 100;
        if ($v === null && isset($px[$r]) && ($t = (float)($p['video_tokens'] ?? $p['video_tokens_without_audio'] ?? 0)) > 0) $v = $t * $px[$r][0] * $px[$r][1] * 24 / 1024;
        if ($v === null) foreach (['duration_seconds', 'duration_seconds_with_audio'] as $k) if ($v === null && isset($p[$k]) && (float)$p[$k] > 0) $v = (float)$p[$k]; // سعر واحد لكل الجودات
        $out[$r] = $v === null ? null : round($v, 4);
    }
    return $out;
}

/**
 * شبكة أمان: بعض الموديلات بترجع الصورة ومعاها شريط فاضي (أبيض أو لون واحد) على حرف.
 * لو الشريط أكتر من 6% من الصورة: نقصه، وبعدين نقص من المنتصف عشان نرجع لنفس نسبة الصورة الأصلية.
 */
function img_trim_bands(string $bytes): string
{
    if (!function_exists('imagecreatefromstring')) return $bytes;
    $im = @imagecreatefromstring($bytes); if (!$im) return $bytes;
    $w = imagesx($im); $h = imagesy($im); if ($w < 64 || $h < 64) { imagedestroy($im); return $bytes; }
    // عمود/صف «فاضي» = كل نقطة فيه قريبة من لون الركن وتقريبًا من غير تفاصيل
    if (!imageistruecolor($im)) imagepalettetotruecolor($im); $ref = imagecolorat($im, 0, 0); $rr = ($ref >> 16) & 255; $rg = ($ref >> 8) & 255; $rb = $ref & 255;
    $flat = function ($x0, $y0, $dx, $dy, $n) use ($im, $rr, $rg, $rb) {
        $bad = 0; $step = max(1, intdiv($n, 60));
        for ($i = 0; $i < $n; $i += $step) { $c = imagecolorat($im, $x0 + $dx * $i, $y0 + $dy * $i); if (abs((($c >> 16) & 255) - $rr) + abs((($c >> 8) & 255) - $rg) + abs(($c & 255) - $rb) > 40) $bad++; }
        return $bad <= 1;
    };
    $l = 0; while ($l < $w * 0.45 && $flat($l, 0, 0, 1, $h)) $l++;
    $r = 0; while ($r < $w * 0.45 && $flat($w - 1 - $r, 0, 0, 1, $h)) $r++;
    $t = 0; while ($t < $h * 0.45 && $flat(0, $t, 1, 0, $w)) $t++;
    $b = 0; while ($b < $h * 0.45 && $flat(0, $h - 1 - $b, 1, 0, $w)) $b++;
    $min = 0.06;
    if ($l < $w * $min) $l = 0; if ($r < $w * $min) $r = 0; if ($t < $h * $min) $t = 0; if ($b < $h * $min) $b = 0;
    if (!$l && !$r && !$t && !$b) { imagedestroy($im); return $bytes; }
    // 3 أو 4 حواف سادة = غالبًا عنصر في نص خلفية سادة (صورة منتج): مانلمسهاش
    if ((int)(bool)$l + (int)(bool)$r + (int)(bool)$t + (int)(bool)$b >= 3) { imagedestroy($im); return $bytes; }
    // لو نفس لون الشريط مالي جزء كبير من وسط الصورة، فهو جزء من التصميم مش شريط زيادة
    $same = 0; $tot = 0; for ($x = (int)($w * 0.3); $x < $w * 0.7; $x += max(1, intdiv($w, 80))) for ($y = (int)($h * 0.3); $y < $h * 0.7; $y += max(1, intdiv($h, 80))) { $c = imagecolorat($im, $x, $y); $tot++; if (abs((($c >> 16) & 255) - $rr) + abs((($c >> 8) & 255) - $rg) + abs(($c & 255) - $rb) <= 40) $same++; }
    if ($tot && $same / $tot > 0.35) { imagedestroy($im); return $bytes; }
    $cw = $w - $l - $r; $ch = $h - $t - $b; if ($cw < $w * 0.4 || $ch < $h * 0.4) { imagedestroy($im); return $bytes; }
    // نرجع لنسبة الصورة الأصلية بقص من المنتصف، وبعدين نكبّر لنفس المقاس
    $ratio = $w / $h; if ($cw / $ch > $ratio) { $nw = (int)round($ch * $ratio); $l += intdiv($cw - $nw, 2); $cw = $nw; } else { $nh = (int)round($cw / $ratio); $t += intdiv($ch - $nh, 2); $ch = $nh; }
    $out = imagecreatetruecolor($w, $h); imagealphablending($out, false); imagesavealpha($out, true); imagecopyresampled($out, $im, 0, 0, $l, $t, $w, $h, $cw, $ch);
    ob_start(); imagepng($out); $png = (string)ob_get_clean(); imagedestroy($im); imagedestroy($out);
    return $png !== '' ? $png : $bytes;
}


/** الألوان الأساسية في صورة (الشعار): بنتجاهل الأبيض والأسود والشفاف، ونجمع الألوان القريبة */
function img_palette(string $path, int $n = 4): array
{
    if (!is_file($path) || !function_exists('imagecreatefromstring')) return [];
    $sz = @getimagesize($path); if (!$sz || $sz[0] * $sz[1] > 16000000) return []; // صورة ضخمة: مانفكّهاش في الذاكرة
    $im = @imagecreatefromstring((string)file_get_contents($path)); if (!$im) return []; if (!imageistruecolor($im)) imagepalettetotruecolor($im); // PNG/GIF بلوحة ألوان: imagecolorat بيرجع رقم مش لون
    $w = imagesx($im); $h = imagesy($im); $step = max(1, (int)floor(sqrt($w * $h / 6000))); $bins = [];
    for ($x = 0; $x < $w; $x += $step) for ($y = 0; $y < $h; $y += $step) {
        $c = imagecolorat($im, $x, $y); $a = ($c >> 24) & 127; if ($a > 80) continue; // شفاف
        $r = ($c >> 16) & 255; $g = ($c >> 8) & 255; $b = $c & 255; $mx = max($r, $g, $b); $mn = min($r, $g, $b);
        if ($mx > 235 && $mn > 225) continue; if ($mx < 25) continue; // أبيض/أسود
        if ($mx - $mn < 18 && $mx > 60 && $mx < 220) continue; // رمادي باهت
        $k = (($r >> 5) << 6) | (($g >> 5) << 3) | ($b >> 5); // تجميع تقريبي
        if (!isset($bins[$k])) $bins[$k] = [0, 0, 0, 0]; $bins[$k][0]++; $bins[$k][1] += $r; $bins[$k][2] += $g; $bins[$k][3] += $b;
    }
    imagedestroy($im); uasort($bins, function ($a, $b) { return $b[0] <=> $a[0]; });
    $out = []; foreach ($bins as $v) { $hex = sprintf('#%02X%02X%02X', (int)($v[1] / $v[0]), (int)($v[2] / $v[0]), (int)($v[3] / $v[0])); $out[] = $hex; if (count($out) >= $n) break; }
    return $out;
}

/** ألوان الشعار من قاعدة المعرفة (لو فيه شعار) */
function kb_logo_palette(int $wid): array
{
    $lg = function_exists('kb_logo') ? kb_logo($wid) : null; if (!$lg || !function_exists('media_file_path')) return [];
    // متخزنة لكل شعار: الحساب بيحصل مرة واحدة لما الشعار يتغير، مش في كل فتحة صفحة
    $ck = 'logo_pal_' . $wid; $c = json_decode((string)setting($ck, ''), true);
    if (is_array($c) && (int)($c['id'] ?? 0) === (int)$lg['id'] && isset($c['p'])) return (array)$c['p'];
    $p = img_palette(media_file_path($wid, $lg), 4); if (!$p) return []; save_setting($ck, json_encode(['id' => (int)$lg['id'], 'p' => $p]));
    return $p;
}
