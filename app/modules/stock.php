<?php
/* صور وفيديوهات مجانية توفّرها المنصة لكل الشركات. المفاتيح على مستوى المنصة (صفحة تكاملات المنصة)، ولا يظهر للشركات اسم المصدر.
 * الصور تعمل دون مفتاح: Openverse، صور الملكية العامة وCC0 فقط. الفيديو يحتاج مفتاح Pixabay أو Pexels. */

/** مفتاح مزود الوسائط للمنصة، أو '' */
function stock_key(string $p): string { return trim((string)decrypt_secret((string)setting('stock_' . $p . '_key', ''))); }

/** المصادر المتاحة لنوع الوسيط بترتيب الاستخدام */
function stock_sources(string $kind): array
{
    $o = []; foreach (['pixabay', 'pexels'] as $p) if (stock_key($p) !== '') $o[] = $p;
    if ($kind === 'image') $o[] = 'openverse';
    return $o;
}

/** طلب إلى المصدر. النتيجة تُحفظ يومًا: كل المصادر تحدّ عدد الطلبات */
function stock_get(string $src, string $path, array $q, ?string $key = null): array
{
    $name = ['pixabay' => 'Pixabay', 'pexels' => 'Pexels', 'openverse' => 'Openverse'][$src]; $test = $key !== null; $key = $key ?? ($src === 'openverse' ? '' : stock_key($src));
    $f = sys_get_temp_dir() . '/aipush_stock_' . md5(json_encode([$src, $path, $q, hash('sha256', $key)])) . '.json';
    if (!$test && is_file($f) && filemtime($f) > time() - 86400 && is_array($j = json_decode((string)@file_get_contents($f), true))) return $j;
    $url = ['pixabay' => 'https://pixabay.com/api/', 'pexels' => 'https://api.pexels.com/', 'openverse' => 'https://api.openverse.org/v1/images/'][$src] . $path;
    $hd = ['Accept: application/json', 'User-Agent: Mozilla/5.0 (compatible; media-search)'];
    if ($src === 'pixabay') $q = ['key' => $key] + $q; elseif ($src === 'pexels') $hd[] = 'Authorization: ' . $key;
    $ch = net_curl_init($url . ($q ? '?' . http_build_query($q) : ''));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HTTPHEADER => $hd]);
    $raw = curl_exec($ch); $st = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    if ($raw === false) { error_log('stock ' . $src . ': ' . $err); throw new RuntimeException(t('تعذّر الاتصال بخدمة %s. حاول بعد قليل.', $name)); }
    if ($st === 401 || $st === 403 || ($src === 'pixabay' && $st === 400 && stripos((string)$raw, 'api key') !== false)) throw new RuntimeException(t('مفتاح %s غير صحيح أو ليس له صلاحية.', $name), 401);
    $j = json_decode((string)$raw, true); if ($st >= 400 || !is_array($j)) throw new RuntimeException(t('خطأ من %s (%s)', $name, $st), $st);
    if (!$test) @file_put_contents($f, $raw, LOCK_EX);
    return $j;
}

/** عنصر موحّد: id يحمل حرف المصدر حتى يُنزَّل من المصدر نفسه */
function stock_item(string $id, string $thumb, int $w, int $h, string $alt, int $dur = 0, string $vid = ''): array
{
    return ['id' => $id, 'thumb' => $thumb, 'w' => $w > 0 ? $w : 4, 'h' => $h > 0 ? $h : 3, 'alt' => mb_substr($alt, 0, 160), 'dur' => $dur, 'vid' => $vid];
}

/** أفضل نسخة MP4 لا يتجاوز ضلعها الأطول 1920: تكفي كل المنصات بحجم معقول */
function stock_best(array $files): array
{
    $ok = array_filter($files, function ($f) { return $f['url'] !== '' && max($f['w'], $f['h']) <= 1920; }) ?: $files;
    usort($ok, function ($a, $b) { return $b['w'] * $b['h'] <=> $a['w'] * $a['h']; });
    return $ok[0] ?? ['url' => '', 'w' => 0, 'h' => 0];
}
function stock_files(string $src, array $p): array
{
    if ($src === 'pixabay') return array_values(array_map(function ($v) { return ['url' => (string)($v['url'] ?? ''), 'w' => (int)($v['width'] ?? 0), 'h' => (int)($v['height'] ?? 0)]; }, array_filter((array)($p['videos'] ?? []), function ($v) { return !empty($v['url']); })));
    return array_values(array_map(function ($v) { return ['url' => (string)$v['link'], 'w' => (int)($v['width'] ?? 0), 'h' => (int)($v['height'] ?? 0)]; }, array_filter((array)($p['video_files'] ?? []), function ($v) { return ($v['file_type'] ?? '') === 'video/mp4' && !empty($v['link']); })));
}

function stock_search_one(string $src, string $kind, string $q, int $page): array
{
    $o = [];
    if ($src === 'pixabay') {
        $r = stock_get($src, $kind === 'video' ? 'videos/' : '', ($q !== '' ? ['q' => mb_substr($q, 0, 100)] : ($kind === 'video' ? ['order' => 'popular'] : ['editors_choice' => 'true'])) + ($kind === 'video' ? [] : ['image_type' => 'photo']) + ['safesearch' => 'true', 'per_page' => 24, 'page' => $page]);
        foreach ((array)($r['hits'] ?? []) as $p) {
            if ($kind === 'image') { $o[] = stock_item('x' . (int)$p['id'], (string)($p['webformatURL'] ?? ''), (int)($p['imageWidth'] ?? 0), (int)($p['imageHeight'] ?? 0), (string)($p['tags'] ?? '')); continue; }
            $b = stock_best(stock_files($src, $p)); $s = (array)($p['videos']['tiny'] ?? $p['videos']['small'] ?? []); if ($b['url'] !== '') $o[] = stock_item('x' . (int)$p['id'], (string)($s['thumbnail'] ?? $p['videos']['medium']['thumbnail'] ?? ''), $b['w'], $b['h'], (string)($p['tags'] ?? ''), (int)($p['duration'] ?? 0), (string)($s['url'] ?? ''));
        }
        return [$o, $page * 24 < (int)($r['totalHits'] ?? 0)];
    }
    if ($src === 'pexels') {
        $r = stock_get($src, $kind === 'video' ? ($q !== '' ? 'videos/search' : 'videos/popular') : ($q !== '' ? 'v1/search' : 'v1/curated'), ($q !== '' ? ['query' => $q] : []) + ['per_page' => 24, 'page' => $page]);
        foreach ((array)($r['photos'] ?? []) as $p) $o[] = stock_item('e' . (int)$p['id'], (string)($p['src']['medium'] ?? ''), (int)$p['width'], (int)$p['height'], (string)($p['alt'] ?? ''));
        foreach ((array)($r['videos'] ?? []) as $p) { $fs = stock_files($src, $p); $b = stock_best($fs); if ($b['url'] === '') continue; usort($fs, function ($a, $c) { return $a['w'] * $a['h'] <=> $c['w'] * $c['h']; }); $o[] = stock_item('e' . (int)$p['id'], (string)($p['image'] ?? ''), $b['w'], $b['h'], '', (int)($p['duration'] ?? 0), $fs[0]['url']); }
        return [$o, !empty($r['next_page'])];
    }
    if ($page > 12) return [[], false];
    $r = stock_get($src, '', ['q' => $q !== '' ? $q : 'business office', 'license' => 'cc0,pdm', 'category' => 'photograph', 'size' => 'large,medium', 'page_size' => 20, 'page' => $page]);
    foreach ((array)($r['results'] ?? []) as $p) if (empty($p['mature']) && !empty($p['id'])) $o[] = stock_item('o' . $p['id'], (string)($p['thumbnail'] ?? ''), (int)($p['width'] ?? 0), (int)($p['height'] ?? 0), (string)($p['title'] ?? ''));
    return [$o, $page < min(12, (int)($r['page_count'] ?? 0))];
}

/** بحث لكل الشركات: ينتقل إلى المصدر التالي إن تعذّر الأول أو لم يجد شيئًا */
function stock_search(string $kind, string $q, int $page): array
{
    $bad = false; $src = stock_sources($kind); if (!$src) throw new RuntimeException(t('مكتبة الفيديو المجانية غير مفعّلة بعد.'));
    foreach ($src as $s) {
        try { [$o, $more] = stock_search_one($s, $kind, $q, $page); if ($o || $page > 1) return [$o, $more]; }
        catch (Throwable $e) { $bad = true; error_log('stock ' . $s . ': ' . $e->getMessage()); }
    }
    if ($bad) throw new RuntimeException(t('تعذّر البحث في المكتبة المجانية الآن. حاول بعد دقيقة.'));
    return [[], false];
}

/** رابط أفضل نسخة من الملف ووصفه */
function stock_file_url(string $kind, string $id): array
{
    if (!preg_match('/^(?:([xe])(\d{1,12})|(o)([0-9a-f-]{36}))$/', $id, $m)) return ['', ''];
    $src = ['x' => 'pixabay', 'e' => 'pexels', 'o' => 'openverse'][$m[1] !== '' ? $m[1] : $m[3]]; $n = $m[1] !== '' ? $m[2] : $m[4]; $url = ''; $alt = '';
    if (!in_array($src, stock_sources($kind), true)) return ['', ''];
    if ($src === 'pixabay') { $p = (array)(stock_get($src, $kind === 'video' ? 'videos/' : '', ['id' => (int)$n])['hits'][0] ?? []); $alt = (string)($p['tags'] ?? ''); $url = $kind === 'video' ? stock_best(stock_files($src, $p))['url'] : (string)($p['largeImageURL'] ?? ''); }
    elseif ($src === 'pexels') { $p = stock_get($src, ($kind === 'video' ? 'videos/videos/' : 'v1/photos/') . (int)$n, []); $alt = (string)($p['alt'] ?? ''); $url = $kind === 'video' ? stock_best(stock_files($src, $p))['url'] : (string)($p['src']['large2x'] ?? $p['src']['large'] ?? ''); }
    else { $p = stock_get($src, $n . '/', []); $alt = (string)($p['title'] ?? ''); if (in_array($p['license'] ?? '', ['cc0', 'pdm'], true)) $url = (string)($p['url'] ?? ''); }
    return [$url, $alt];
}

/** ينزّل الملف المختار إلى مكتبة الشركة ويعيد صفه. $kind: image أو video */
function stock_add(int $wid, string $kind, string $id): array
{
    try { [$url, $alt] = stock_file_url($kind, $id); }
    catch (Throwable $e) { error_log('stock add: ' . $e->getMessage()); $url = ''; if ($e->getCode() !== 404) throw new RuntimeException(t('تعذّر جلب الملف الآن. حاول مرة أخرى أو اختر غيره.')); }
    if ($url === '') throw new RuntimeException(t('هذا الملف لم يعد متاحًا. اختر غيره.'));
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); // التنزيل قد يطول: لا يحجز بقية الصفحات
    @set_time_limit(180);
    $r = safe_fetch($url, ['file' => true, 'max' => ($kind === 'video' ? 100 : 25) * 1048576, 'timeout' => $kind === 'video' ? 120 : 40, 'headers' => [], 'ua' => 'Mozilla/5.0 (compatible; media-search)']);
    if (!empty($r['err'])) { error_log('stock file: ' . $r['err']); throw new RuntimeException(t('تعذّر جلب الملف الآن. حاول مرة أخرى أو اختر غيره.')); }
    try {
        $mime = (string)mime_content_type($r['file']); $ok = $kind === 'video' ? ['video/mp4'] : ['image/jpeg', 'image/png', 'image/webp'];
        if (!in_array($mime, $ok, true)) throw new RuntimeException(t('نوع الملف ده مش مسموح: %s', $mime));
        $nm = trim((string)preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_substr($alt, 0, 50)), '-') ?: ($kind === 'video' ? 'video' : 'photo');
        $row = media_store_path($wid, $r['file'], $nm . '-' . substr(md5($id), 0, 5) . '.' . media_types()[$mime], $mime, $kind === 'video' ? 'Stock Videos' : 'Stock Photos');
    } finally { @unlink($r['file']); }
    log_activity('media.stock', $kind);
    return $row;
}
