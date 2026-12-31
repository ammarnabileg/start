<?php
/**
 * البقاء مسجّلًا: بعد انتهاء الجلسة أو إغلاق المتصفح يعود الجهاز وحده دون كلمة مرور.
 * الكوكي يحمل رمز الجهاز نفسه المسجّل في user_sessions، فإنهاء الجهاز من «حسابي» أو الخروج يبطله فورًا،
 * ومعه توقيع مبني على بصمة كلمة المرور، فتغييرها يبطل كل الأجهزة الأخرى.
 */
const KEEP_CK = 'zkeep';
const KEEP_FOR = 31536000;                    // سنة تتجدد مع الاستعمال. المتصفحات لا تقبل أكثر من 400 يوم
const KEEP_FROM = '2026-12-31 11:15:00';      // أجهزة قبل هذا التاريخ بلا كوكي، فتبقى على قاعدة الثماني ساعات

function keep_mac(string $sk, string $fp): string { return hash_hmac('sha256', 'keep|' . $sk . '|' . $fp, (string)(app_config()['app_key'] ?? 'shohad')); }
function keep_cookie(string $v): void
{
    if (headers_sent()) return;
    setcookie(KEEP_CK, $v, ['expires' => $v === '' ? time() - 3600 : time() + KEEP_FOR, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'httponly' => true, 'samesite' => 'Lax']);
}
/** [رمز الجهاز، وقت الإصدار، التوقيع] أو null */
function keep_read(): ?array
{
    $c = $_COOKIE[KEEP_CK] ?? ''; return is_string($c) && preg_match('/^([a-f0-9]{48})\.(\d{10})\.([a-f0-9]{64})$/', $c, $m) ? [$m[1], (int)$m[2], $m[3]] : null;
}
/** رمز النماذج ثابت للجهاز: صفحة بقيت مفتوحة حتى انتهت جلستها تُحفظ دون إعادة تحميل */
function keep_csrf(string $sk): string { return keep_mac($sk, 'csrf'); }

/** قبل أول قراءة للمستخدم في الطلب: لا جلسة، والكوكي صالح، فتُفتح جلسة جديدة للجهاز نفسه */
function keep_restore(): void
{
    if (!empty($_SESSION['uid']) || !isset($_COOKIE[KEEP_CK]) || DEMO_MODE || session_status() !== PHP_SESSION_ACTIVE) return;
    $k = keep_read(); $r = null;
    if ($k) $r = sec_try(function () use ($k) {
        $st = db()->prepare("SELECT s.user_id, u.password_hash FROM user_sessions s JOIN users u ON u.id = s.user_id WHERE s.tok = ? AND s.ended_at IS NULL AND s.last_seen > ? AND COALESCE(u.status, 'active') = 'active'");
        $st->execute([hash('sha256', $k[0]), gmdate('Y-m-d H:i:s', time() - KEEP_FOR)]); return $st->fetch() ?: null;
    });
    $fp = $r ? substr(hash('sha256', (string)$r['password_hash']), 0, 16) : '';
    if (!$r || !hash_equals(keep_mac($k[0], $fp), $k[2])) { keep_cookie(''); unset($_COOKIE[KEEP_CK]); return; }
    $was = array_intersect_key($_SESSION, array_flip(['invite_token', 'after_login', 'grow', 'flash'])); session_regenerate_id(true);
    $_SESSION = $was + ['uid' => (int)$r['user_id'], 'pwfp' => $fp, 'sk' => $k[0], 'csrf' => keep_csrf($k[0])];
}

/** بعد الدخول: يُعطى الكوكي، ويُجدَّد كل أسبوع وبعد تغيير كلمة المرور. لا يُعطى لدخول المدير بحساب غيره ولا لجلسة نظام خارجي */
function keep_due(): string
{
    if (DEMO_MODE || empty($_SESSION['uid']) || empty($_SESSION['sk']) || empty($_SESSION['pwfp']) || !empty($_SESSION['impersonator']) || !empty($_SESSION['xl'])) return '';
    $sk = (string)$_SESSION['sk']; $m = keep_mac($sk, (string)$_SESSION['pwfp']); $k = keep_read();
    return !$k || $k[0] !== $sk || !hash_equals($m, $k[2]) || $k[1] < time() - 7 * 86400 ? $sk . '.' . time() . '.' . $m : '';
}
function keep_sync(): void
{
    $v = keep_due(); if ($v !== '') keep_cookie($v);
    // الشركة المفتوحة تعود هي نفسها، حتى لو فُتحت بدعوة أو ربط لا من قائمة التبديل. دخول الدعم المؤقت لا يُحفظ
    $w = (int)($_SESSION['ws'] ?? 0); $k = 'last_ws_u' . (int)($_SESSION['uid'] ?? 0);
    if ($w && keep_read() && empty($_SESSION['impersonator']) && empty($_SESSION['xl']) && empty($_SESSION['admin_enter'][$w]) && (string)setting($k, '') !== (string)$w) save_setting($k, (string)$w);
}
