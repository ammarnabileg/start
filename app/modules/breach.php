<?php
/**
 * فحص التسريبات (مجاني بالكامل):
 * - كلمات المرور: Pwned Passwords (k-anonymity): بنبعت أول 5 حروف من SHA-1 بس، وكلمة المرور ماتخرجش من السيرفر.
 * - إيميلات الفريق: XposedOrNot (مجاني ومن غير مفتاح). النتيجة متخزنة 7 أيام.
 * لو الخدمة مش متاحة: مانمنعش المستخدم (fail-open) عشان التسجيل مايقفش.
 */
function pwned_password_count(string $pw): ?int
{
    if ($pw === '') return 0;
    $h = strtoupper(sha1($pw)); $pre = substr($h, 0, 5); $suf = substr($h, 5);
    try {
        $ch = net_curl_init('https://api.pwnedpasswords.com/range/' . $pre);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 4, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_HTTPHEADER => ['Add-Padding: true', 'User-Agent: Mozilla/5.0 (compatible; link-check)']]);
        $body = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($body === false || $code !== 200) return null;
        foreach (explode("\n", (string)$body) as $ln) {
            [$s, $n] = array_pad(explode(':', trim($ln)), 2, '0');
            if ($s === $suf) return (int)$n;
        }
        return 0;
    } catch (Throwable $e) { return null; }
}

/** رسالة خطأ لو كلمة المرور مسرّبة، أو null */
function pwned_password_error(string $pw): ?string
{
    $n = pwned_password_count($pw);
    return $n ? t('كلمة المرور هذه ظهرت في تسريبات بيانات سابقة (%s مرة)، فهي غير آمنة. اختر كلمة مرور أخرى.', number_format($n)) : null;
}

/** تسريبات إيميل: ['ok'=>bool, 'breaches'=>[...], 'err'=>?] */
function xon_email_breaches(string $email, bool $fresh = false): array
{
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'breaches' => [], 'err' => 'bad email'];
    $key = 'xon_' . substr(sha1($email), 0, 24);
    if (!$fresh && ($c = json_decode((string)setting($key, ''), true)) && ($c['at'] ?? 0) > time() - 7 * 86400) return ['ok' => true, 'breaches' => $c['b'], 'at' => $c['at']];
    try {
        $ch = net_curl_init('https://api.xposedornot.com/v1/check-email/' . rawurlencode($email));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_HTTPHEADER => ['User-Agent: Mozilla/5.0 (compatible; link-check)']]);
        $body = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($body === false) return ['ok' => false, 'breaches' => [], 'err' => 'network'];
        $j = json_decode((string)$body, true);
        if ($code === 404 || (is_array($j) && isset($j['Error']))) $b = []; // مش موجود في أي تسريب
        elseif ($code === 200 && is_array($j)) $b = array_values(array_map('strval', (array)($j['breaches'][0] ?? [])));
        else return ['ok' => false, 'breaches' => [], 'err' => 'http ' . $code];
        save_setting($key, json_encode(['at' => time(), 'b' => $b]));
        return ['ok' => true, 'breaches' => $b, 'at' => time()];
    } catch (Throwable $e) { return ['ok' => false, 'breaches' => [], 'err' => $e->getMessage()]; }
}
