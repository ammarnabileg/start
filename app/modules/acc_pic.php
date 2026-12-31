<?php
/** صور الحسابات المرتبطة: روابط المنصات مؤقتة وتنتهي، فتُحفظ نسخة على الخادم عند أول عرض وتبقى بعد انتهاء الرابط */
const ACC_PIC_HOSTS = '/(^|\.)(licdn\.com|fbcdn\.net|fbsbx\.com|cdninstagram\.com|whatsapp\.net|twimg\.com|tiktokcdn(-[a-z]+)?\.com|ggpht\.com|googleusercontent\.com|pinimg\.com|redd\.it|redditmedia\.com|bsky\.app|sc-cdn\.net|zernio\.com)$/i';
function acc_pic_file(string $id): string { return UPLOADS_DIR . '/logos/' . sha1('acc|' . $id) . '.img'; }
function acc_pic_sig(string $id, string $u): string { return substr(hash_hmac('sha256', 'acc_pic|' . $id . '|' . $u, app_key()), 0, 24); }
/** الصورة نفسها برابط متجدد: المسار ثابت والتوقيع وحده يتغير */
function acc_pic_key(string $u): string { return sha1((string)parse_url($u, PHP_URL_HOST) . (string)parse_url($u, PHP_URL_PATH) . (strpos($u, 'fbsbx.com') !== false ? (string)(function ($q) { parse_str($q, $a); return is_scalar($a['asid'] ?? $a['psid'] ?? '') ? (string)($a['asid'] ?? $a['psid'] ?? '') : ''; })((string)parse_url($u, PHP_URL_QUERY)) : '')); }
/** لينكدإن: e بالثواني، وفيسبوك وإنستغرام: oe بالنظام الستّ عشري، وتيك توك: x-expires */
function acc_pic_dead(string $u): bool
{
    parse_str((string)parse_url($u, PHP_URL_QUERY), $q); $g = function ($k) use ($q) { return is_string($q[$k] ?? null) ? $q[$k] : ''; };
    $t = 0; if (ctype_digit($g('e')) && strlen($g('e')) === 10) $t = (int)$g('e'); elseif (preg_match('/^[0-9a-f]{8}$/i', $g('oe'))) $t = (int)hexdec($g('oe')); elseif (ctype_digit($g('x-expires')) && strlen($g('x-expires')) === 10) $t = (int)$g('x-expires');
    return $t > 0 && $t <= time();
}
/** رابط العرض لحساب: النسخة المحفوظة، أو طلب حفظها، أو فارغ فيظهر الحرف الأول */
function acc_pic(array $a): string
{
    $u = is_string($a['profilePicture'] ?? null) ? trim($a['profilePicture']) : ''; $id = is_scalar($a['_id'] ?? null) ? (string)$a['_id'] : '';
    if ($id === '' || ($u !== '' && !preg_match('~^https://~i', $u))) return $u;
    if ($u !== '' && !preg_match(ACC_PIC_HOSTS, (string)parse_url($u, PHP_URL_HOST))) return $u;
    $f = acc_pic_file($id); $mine = co_logo_url($f); $m = $u !== '' ? json_decode((string)@file_get_contents($f . '.src'), true) : null; $m = is_array($m) ? $m : [];
    if ($u === '' || acc_pic_dead($u)) return $mine;
    if ($mine !== '' && ($m['k'] ?? '') === acc_pic_key($u)) return $mine;
    if (($m['bad'] ?? '') === sha1($u) && (int)($m['at'] ?? 0) > time() - 3600) return $mine; // تعذّر جلبها قبل قليل
    return url('acc_pic', ['id' => $id, 'u' => $u, 's' => acc_pic_sig($id, $u)]);
}
/** تُجلب مرة وتُحفظ. عند الفشل تبقى النسخة السابقة كما هي */
function acc_pic_save(string $id, string $u): string
{
    $f = acc_pic_file($id); if (!is_dir(dirname($f))) @mkdir(dirname($f), 0755, true);
    $put = function (string $p, string $b): bool { $t = $p . '.' . bin2hex(random_bytes(4)); if (@file_put_contents($t, $b) === strlen($b) && @rename($t, $p)) return true; @unlink($t); return false; };
    $r = safe_fetch($u, ['ua' => 'Mozilla/5.0 (compatible; media-fetch)', 'max' => 1500000, 'timeout' => 8, 'accept' => '~^image/~i']); $b = empty($r['err']) ? (string)($r['body'] ?? '') : '';
    if ($b !== '' && strlen($b) < 1500000 && co_logo_type($b) !== '' && $put($f, $b)) { $put($f . '.src', (string)json_encode(['k' => acc_pic_key($u)])); clearstatcache(true, $f); return $f; }
    $m = json_decode((string)@file_get_contents($f . '.src'), true); $put($f . '.src', (string)json_encode(['k' => is_array($m) ? (string)($m['k'] ?? '') : '', 'bad' => sha1($u), 'at' => time()]));
    return @filesize($f) ? $f : '';
}
