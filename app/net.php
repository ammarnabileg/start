<?php
/**
 * كل اتصالات الشبكة الخارجية في المنصة بتعدّي من هنا.
 * في الديمو: ممنوع أي اتصال خارجي — الطلب بيتوجّه لعنوان مقفول محليًا فيفشل فورًا
 * (حاجز أخير؛ الخدمات نفسها ليها محاكاة في app/demo/sim.php قبل ما توصل هنا).
 */
/** WebP ثابتة (غير متحركة) */
function webp_still(string $path): bool
{
    $h = (string)@file_get_contents($path, false, null, 0, 32); if (strlen($h) < 21 || substr($h, 0, 4) !== 'RIFF' || substr($h, 8, 4) !== 'WEBP') return false;
    return !(substr($h, 12, 4) === 'VP8X' && (ord($h[20]) & 2));
}
/** إنستغرام ومنصات أخرى ترفض WebP: نسخة JPG، أو PNG إن كان فيها شفافية. null = ليست WebP ثابتة أو تعذّر التحويل، فيُرسل الأصل. على المستدعي حذف الملف */
function webp_convert(string $path): ?string
{
    if (!function_exists('imagecreatefromwebp') || !webp_still($path)) return null;
    $gi = @getimagesize($path); if (!$gi || $gi[0] * $gi[1] > 50000000) return null;
    $m = trim((string)ini_get('memory_limit')); if ($m !== '-1' && (int)$m < 512 && $gi[0] * $gi[1] > 8000000) @ini_set('memory_limit', '512M');
    $im = @imagecreatefromwebp($path); if (!$im) return null;
    $h = (string)file_get_contents($path, false, null, 0, 32); $k = substr($h, 12, 4); $clear = false; // الشفافية محتملة: نتأكد من البكسلات
    if ($k === 'VP8L' || ($k === 'VP8X' && (ord($h[20]) & 16))) { $w = imagesx($im); $hh = imagesy($im); $sx = max(1, intdiv($w, 400)); $sy = max(1, intdiv($hh, 400)); for ($y = 0; $y < $hh && !$clear; $y += $sy) for ($x = 0; $x < $w; $x += $sx) if (((imagecolorat($im, $x, $y) >> 24) & 127) > 2) { $clear = true; break; } }
    $out = (string)tempnam(sys_get_temp_dir(), 'wj'); if ($clear) imagesavealpha($im, true);
    $ok = $clear ? @imagepng($im, $out, 7) : @imagejpeg($im, $out, 92); imagedestroy($im);
    if (!$ok || !@filesize($out)) { @unlink($out); return null; }
    return $out;
}

function net_curl_init(?string $url = null)
{
    if (defined('DEMO_MODE') && DEMO_MODE) {
        if (function_exists('demo_net_blocked')) demo_net_blocked((string)$url);
        // كل الاتصالات بتتحول لمنفذ ميت حتى لو المنادي غيّر الرابط بعدين (CONNECT_TO + PROXY على مستوى الاتصال)
        $ch = curl_init('http://127.0.0.1:9/demo-network-blocked');
        curl_setopt_array($ch, [CURLOPT_CONNECT_TO => ['::127.0.0.1:9'], CURLOPT_PROXY => 'http://127.0.0.1:9', CURLOPT_NOPROXY => '', CURLOPT_CONNECTTIMEOUT => 2]);
        return $ch;
    }
    return $url === null ? curl_init() : curl_init($url);
}
/**
 * جلب رابط كتبه المستخدم بأمان (ضد SSRF):
 * - http/https بس، وبورتات الويب المعروفة بس.
 * - الدومين بيتحل لعنوان IP مرة واحدة، والعنوان لازم يكون عام (مش شبكة داخلية ولا محجوز)،
 *   وبعدين الاتصال بيتثبت على نفس العنوان (CURLOPT_RESOLVE) عشان مايتغيرش بين الفحص والاتصال (DNS rebinding).
 * - التحويلات (redirect) بتتتبع يدوي، وكل تحويل بيتفحص من الأول.
 * - حد أقصى للحجم والوقت.
 * في الاختبارات بس (UI_FIXTURES) مسموح بـ 127.0.0.1.
 *
 * $o: max (بايت)، accept (regex لنوع المحتوى)، file (true = يحفظ في ملف مؤقت)، ua، headers
 * بيرجع ['url', 'body' | 'file', 'type', 'code'] أو ['err' => رسالة]
 */
function safe_fetch(string $url, array $o = []): array
{
    $max = (int)($o['max'] ?? 600000);
    $fx = (bool)getenv('UI_FIXTURES');
    for ($hop = 0; $hop < 5; $hop++) {
        if (!preg_match('~^https?://~i', $url)) return ['err' => t('اكتب رابط يبدأ بـ https://')];
        $p = parse_url($url);
        $host = strtolower((string)($p['host'] ?? ''));
        if ($host === '' || isset($p['user']) || isset($p['pass'])) return ['err' => t('الرابط مش صحيح.')];
        $scheme = strtolower((string)$p['scheme']);
        $port = (int)($p['port'] ?? ($scheme === 'https' ? 443 : 80));
        if (!in_array($port, [80, 443, 8080, 8443], true) && !($fx && $host === '127.0.0.1')) return ['err' => t('الرابط ده مش متاح.')];
        $ips = $fx && in_array($host, ['127.0.0.1', 'localhost'], true) ? ['127.0.0.1'] : (@gethostbynamel($host) ?: []);
        if (!$ips) return ['err' => t('مش قادرين نوصل للموقع ده.')];
        foreach ($ips as $ip) {
            if (!safe_fetch_public_ip($ip) && !($fx && $ip === '127.0.0.1')) return ['err' => t('الرابط ده مش متاح.')];
        }
        $ch = net_curl_init($url);
        $size = 0; $body = ''; $fh = null; $tmp = null;
        if (!empty($o['file'])) { $tmp = tempnam(sys_get_temp_dir(), 'sf'); $fh = fopen($tmp, 'wb'); }
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => (int)($o['timeout'] ?? 12), CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_RESOLVE => [$host . ':' . $port . ':' . $ips[0]],
            CURLOPT_USERAGENT => (string)($o['ua'] ?? 'Mozilla/5.0 (compatible; AIPush/1.0)'),
            CURLOPT_HTTPHEADER => (array)($o['headers'] ?? ['Accept-Language: ar,en;q=0.8']),
            CURLOPT_HEADERFUNCTION => function ($c, $h) { return strlen($h); },
            CURLOPT_WRITEFUNCTION => function ($c, $d) use (&$size, &$body, $fh, $max) {
                $code = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
                if ($code >= 300 && $code < 400) return strlen($d); // جسم التحويل مش مهم
                $size += strlen($d);
                if ($size > $max) { if ($fh) return 0; $body .= substr($d, 0, max(0, $max - strlen($body))); return 0; }
                if ($fh) fwrite($fh, $d); else $body .= $d;
                return strlen($d);
            },
        ]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $type = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $loc = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        curl_close($ch);
        if ($fh) fclose($fh);
        if ($code >= 300 && $code < 400 && $loc !== '') { if ($tmp) @unlink($tmp); $url = $loc; continue; }
        $tooBig = $size > $max;
        if ($code === 0 || $code >= 400 || ($fh && $tooBig) || (!$fh && $body === '' && !$tmp)) { if ($tmp) @unlink($tmp); return ['err' => $code >= 400 ? t('الموقع رد بخطأ (%s).', $code) : t('مش قادرين نوصل للموقع ده.')]; }
        if (!empty($o['accept']) && $type !== '' && !preg_match($o['accept'], $type)) { if ($tmp) @unlink($tmp); return ['err' => t('الرابط ده مش صفحة ويب.')]; }
        return ['url' => $url, 'code' => $code, 'type' => $type] + ($tmp ? ['file' => $tmp] : ['body' => $body]);
    }
    return ['err' => t('تحويلات كتير.')];
}

/** عنوان IPv4 عام (مش داخلي ولا محجوز ولا loopback ولا link-local زي 169.254.x.x) */
function safe_fetch_public_ip(string $ip): bool
{
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
    $n = ip2long($ip);
    foreach (['0.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '192.0.0.0/24', '198.18.0.0/15', '224.0.0.0/3'] as $cidr) {
        [$net, $bits] = explode('/', $cidr);
        $mask = -1 << (32 - (int)$bits);
        if (($n & $mask) === (ip2long($net) & $mask)) return false;
    }
    return true;
}

/** رسالة واضحة للعميل لما خدمة خارجية ماتردش؛ التفاصيل التقنية (curl) بتروح للّوج بس */
function net_friendly(string $service, string $techErr = ''): string
{
    if ($techErr !== '') error_log($service . ' connect: ' . $techErr);
    return t('تعذّر الاتصال بخدمة %s الآن. غالبًا مشكلة مؤقتة؛ حاول مرة أخرى بعد دقائق.', $service);
}

