<?php
/** شعارات الشركات من نطاقاتها: تُجلب مرة واحدة على الخادم وتُحفظ، فلا يتصل متصفح المستخدم بأي طرف خارجي ولا يُصرف رصيد */
const CO_LOGO_TYPES = [IMAGETYPE_PNG => 'image/png', IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_GIF => 'image/gif', IMAGETYPE_WEBP => 'image/webp'];
function co_logo_dir(): string { return UPLOADS_DIR . '/logos'; }
function co_logo_file(string $dom): string { return co_logo_dir() . '/' . sha1($dom) . '.img'; }
/** نوع الصورة إن كانت صورة نقطية بحجم مقبول، وإلا سلسلة فارغة (لا SVG: قد يحمل سكربت) */
function co_logo_type(string $bin, int $min = 24): string
{
    $i = $bin === '' ? false : @getimagesizefromstring($bin);
    return $i && isset(CO_LOGO_TYPES[$i[2]]) && min($i[0], $i[1]) >= $min && max($i[0], $i[1]) <= 2000 ? CO_LOGO_TYPES[$i[2]] : '';
}
/** مسار الشعار المحفوظ، أو null إن لم يوجد شعار. الغياب يُحفظ أيضًا: 7 أيام، ثم نحاول ثانية */
function co_logo_get(string $dom, bool $wait = false): ?string
{
    $f = co_logo_file($dom); $have = @filesize($f);
    if ($have) return $f;
    if ($have === 0 && filemtime($f) > time() - 7 * 86400) return null;
    if (!is_dir(co_logo_dir())) @mkdir(co_logo_dir(), 0755, true);
    // جلبان معًا على الأكثر: القائمة تطلب عشرات الشعارات دفعة واحدة، وعمليات PHP على الخادم محدودة. الباقي يظهر في الزيارة التالية
    $slot = null; for ($i = 0; $i < 2 && !$slot; $i++) { $h = @fopen(co_logo_dir() . '/.slot' . $i, 'c'); if ($h && flock($h, LOCK_EX | ($wait ? 0 : LOCK_NB))) $slot = $h; elseif ($h) fclose($h); }
    if (!$slot) { $GLOBALS['co_logo_busy'] = true; return null; }
    clearstatcache(true, $f); if (($sz = @filesize($f)) !== false && filemtime($f) > time() - 60) return $sz ? $f : null; // جلبه طلب آخر للتو
    $bin = ''; $o = ['ua' => 'Mozilla/5.0 (compatible; media-fetch)', 'max' => 400000, 'timeout' => 6, 'accept' => '~^image/~i'];
    $lq = db()->prepare("SELECT logo FROM crm_companies WHERE domain = ? AND logo LIKE 'https://%' LIMIT 1"); $lq->execute([$dom]); $src = array_filter([(string)$lq->fetchColumn()]); // شعار جلبناه من قبل للشركة نفسها
    foreach (array_merge($src, ['https://www.google.com/s2/favicons?sz=128&domain=' . rawurlencode($dom), 'https://' . $dom . '/apple-touch-icon.png']) as $u) {
        $r = safe_fetch($u, $o); if (empty($r['err']) && co_logo_type((string)($r['body'] ?? '')) !== '') { $bin = (string)$r['body']; break; }
    }
    $tmp = $f . '.' . bin2hex(random_bytes(4)); // كتابة كاملة ثم تبديل: لا يُقرأ ملف ناقص
    if (@file_put_contents($tmp, $bin) === false || !@rename($tmp, $f)) { @unlink($tmp); return null; }
    clearstatcache(true, $f);
    return $bin !== '' ? $f : null;
}
/** يخرج الشعار أو 404. لا يُستدعى إلا بنطاق شركة محفوظة لدى المستخدم */
function co_logo_send(string $dom): void
{
    $f = $dom !== '' ? co_logo_get($dom) : null; while (ob_get_level()) ob_end_clean();
    if (!$f) { http_response_code(204); header('Cache-Control: ' . (empty($GLOBALS['co_logo_busy']) ? 'private, max-age=86400' : 'no-store')); exit; }
    $b = (string)file_get_contents($f); header('Content-Type: ' . (co_logo_type($b) ?: 'application/octet-stream')); header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . strlen($b)); header('Cache-Control: private, max-age=2592000'); echo $b; exit;
}
/** صورة فوق الحرف الأول: إن لم يوجد شعار تُزال ويبقى الحرف */
function co_logo_img(int $id, ?string $dom): string
{
    $d = tg_domain((string)$dom); if ($d === '') return ''; $f = co_logo_file($d); if (@filesize($f) === 0 && filemtime($f) > time() - 7 * 86400) return ''; // بحثنا قبل أيام ولم نجد شعارًا
    return '<img class="co-lg" src="' . e(co_logo_url($f) ?: url('vendors', ['ajax' => 'logo', 'id' => $id])) . '" alt="" loading="lazy" decoding="async" width="40" height="40" onload="this.parentNode.classList.add(\'has-lg\')" onerror="this.remove()">';
}
