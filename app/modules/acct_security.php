<?php
/**
 * أمان حساب المستخدم: الأجهزة المفتوحة وسجل الدخول، والتحقق بخطوتين (TOTP، RFC 6238).
 * كل جدول يُنشأ عند أول استخدام، والقراءة قبل إنشائه تعني «لا يوجد» دون خطأ.
 */

const SESS_LIVE = 28800; // عمر ملف الجلسة من آخر نشاط، كما في start_session. بعدها يعود الجهاز بكوكي stay_in
const TFA_WAIT = 300;    // مهلة كتابة الرمز بعد كلمة المرور

/** يشغّل $fn، وإن كان الجدول غير موجود يرجع $none. أي خطأ آخر يمر كما هو: لا نتجاوز التحقق بسبب عطل */
function sec_try(callable $fn, $none = null)
{
    try { return $fn(); } catch (PDOException $e) { if ((string)$e->getCode() === '42S02') return $none; throw $e; }
}

/* ---------- الأجهزة وسجل الدخول ---------- */

function sess_table(): void
{
    if (sec_try(function () { db()->query('SELECT 1 FROM user_sessions LIMIT 1'); return true; }, false)) return;
    db()->exec('CREATE TABLE IF NOT EXISTS user_sessions (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, tok CHAR(64) NOT NULL, ua VARCHAR(255) NOT NULL DEFAULT \'\', ip VARCHAR(64) NOT NULL DEFAULT \'\', created_at DATETIME NOT NULL, last_seen DATETIME NOT NULL, ended_at DATETIME NULL, UNIQUE KEY tok (tok), KEY usr (user_id, last_seen)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
}

/** يسجّل الجلسة الحالية جهازًا مفتوحًا. المفتاح رمز عشوائي داخل الجلسة، ولا يُحفظ منه إلا بصمته */
function sess_open(int $uid): void
{
    if ($uid < 1 || (defined('DEMO_MODE') && DEMO_MODE) || !empty($_SESSION['impersonator'])) return;
    try {
        sess_table(); $sk = bin2hex(random_bytes(24)); $n = gmdate('Y-m-d H:i:s');
        $ua = mb_scrub(mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255), 'UTF-8');
        db()->prepare('INSERT INTO user_sessions (user_id, tok, ua, ip, created_at, last_seen) VALUES (?,?,?,?,?,?)')->execute([$uid, hash('sha256', $sk), $ua, client_ip(), $n, $n]);
        $_SESSION['sk'] = $sk; if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = keep_csrf($sk);
        db()->prepare('DELETE FROM user_sessions WHERE user_id = ? AND last_seen < ?')->execute([$uid, gmdate('Y-m-d H:i:s', time() - KEEP_FOR)]);
    } catch (Throwable $e) { error_log('sess_open: ' . $e->getMessage()); } // تعذّر السجل لا يمنع الدخول
}

/** هل ما زالت هذه الجلسة مفتوحة؟ جلسة بلا رمز (أُنشئت قبل هذه الميزة) تمر كما هي */
function sess_alive(string $sk, int $uid): bool
{
    return (bool)sec_try(function () use ($sk, $uid) {
        $h = hash('sha256', $sk);
        $st = db()->prepare('SELECT id, last_seen, ended_at FROM user_sessions WHERE tok = ? AND user_id = ?'); $st->execute([$h, $uid]); $r = $st->fetch();
        if (!$r || $r['ended_at'] !== null) return false;
        if (strtotime($r['last_seen'] . ' UTC') < time() - 300) db()->prepare('UPDATE user_sessions SET last_seen = ?, ip = ? WHERE id = ?')->execute([gmdate('Y-m-d H:i:s'), client_ip(), $r['id']]);
        return true;
    }, true);
}

/** يُنهي جلسات المستخدم: واحدة برقمها، أو كلها عدا المستثناة برمزها. يرجع العدد */
function sess_end(int $uid, ?int $id = null, string $exceptSk = ''): int
{
    return (int)sec_try(function () use ($uid, $id, $exceptSk) {
        $sql = 'UPDATE user_sessions SET ended_at = ? WHERE user_id = ? AND ended_at IS NULL'; $p = [gmdate('Y-m-d H:i:s'), $uid];
        if ($id !== null) { $sql .= ' AND id = ?'; $p[] = $id; }
        if ($exceptSk !== '') { $sql .= ' AND tok <> ?'; $p[] = hash('sha256', $exceptSk); }
        $st = db()->prepare($sql); $st->execute($p); return $st->rowCount();
    }, 0);
}

function sess_end_token(int $uid, string $sk): void { try { db()->prepare('UPDATE user_sessions SET ended_at = ? WHERE user_id = ? AND tok = ? AND ended_at IS NULL')->execute([gmdate('Y-m-d H:i:s'), $uid, hash('sha256', $sk)]); } catch (Throwable $e) {} }

/** أجهزة المستخدم: المفتوحة الآن، ثم الدخول السابق */
function sess_list(int $uid): array
{
    $rows = (array)sec_try(function () use ($uid) { $st = db()->prepare('SELECT * FROM user_sessions WHERE user_id = ? ORDER BY last_seen DESC, id DESC LIMIT 60'); $st->execute([$uid]); return $st->fetchAll(); }, []);
    $me = !empty($_SESSION['sk']) && empty($_SESSION['impersonator']) ? hash('sha256', (string)$_SESSION['sk']) : ''; $o = ['on' => [], 'past' => []];
    foreach ($rows as $r) {
        $r['me'] = $me !== '' && hash_equals($me, (string)$r['tok']); unset($r['tok']);
        $r['dev'] = ua_label((string)$r['ua']);
        $live = $r['me'] || ($r['ended_at'] === null && strtotime($r['last_seen'] . ' UTC') > time() - ($r['last_seen'] >= KEEP_FROM ? KEEP_FOR : SESS_LIVE));
        if ($r['me']) array_unshift($o['on'], $r); elseif ($live) $o['on'][] = $r; else $o['past'][] = $r;
    }
    return $o;
}

/** «Chrome على Windows» من ترويسة المتصفح: [الاسم، هاتف؟] */
function ua_label(string $ua): array
{
    $b = ''; foreach (['Edg' => 'Edge', 'OPR/' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'Firefox|FxiOS' => 'Firefox', 'Chrome|CriOS' => 'Chrome', 'Safari' => 'Safari'] as $re => $n) if (preg_match('#' . $re . '#', $ua)) { $b = $n; break; }
    $s = ''; foreach (['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Macintosh|Mac OS' => 'Mac', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux'] as $re => $n) if (preg_match('#' . $re . '#', $ua)) { $s = $n; break; }
    $mob = (bool)preg_match('#iPhone|Android|Mobile#', $ua);
    return [$b !== '' && $s !== '' ? t('%s على %s', $b, $s) : ($b ?: ($s ?: t('جهاز غير معروف'))), $mob];
}

/** الجهاز نفسه من العنوان نفسه سطر واحد بعدد جلساته. الجلسة الحالية تبقى وحدها */
function sess_group(array $rows): array
{
    $o = [];
    foreach ($rows as $r) { $k = $r['me'] ? 'me' : $r['dev'][0] . '|' . $r['ip']; if (isset($o[$k])) { $o[$k]['n']++; $o[$k]['ids'][] = (int)$r['id']; if ($r['created_at'] < $o[$k]['created_at']) $o[$k]['created_at'] = $r['created_at']; } else $o[$k] = $r + ['n' => 1, 'ids' => [(int)$r['id']]]; }
    return array_values($o);
}

/* ---------- تغيير بريد الدخول ---------- */

const EC_HOURS = 24;
/** تغيّر كلمة المرور أو البريد الحالي بعد الطلب يبطله */
function ec_fp(string $email, string $hash): string { return hash('sha256', strtolower($email) . '|' . $hash); }
function ec_on(): bool { return smtp_platform_config() !== null && site_base() !== ''; }
/** طلب التغيير القائم. تغيير كلمة المرور أو انتهاء المهلة يبطله */
function ec_row(int $uid): ?array
{
    return sec_try(function () use ($uid) { $st = db()->prepare('SELECT c.*, u.email em, u.password_hash ph FROM email_changes c JOIN users u ON u.id = c.user_id WHERE c.user_id = ? AND c.expires_at > ?'); $st->execute([$uid, gmdate('Y-m-d H:i:s')]); $r = $st->fetch(); if (!$r || !hash_equals((string)$r['fp'], ec_fp((string)$r['em'], (string)$r['ph']))) return null; unset($r['ph'], $r['em']); return $r; }, null) ?: null;
}
function ec_start(array $u, string $new): void
{
    $o = bin2hex(random_bytes(32)); $n = bin2hex(random_bytes(32)); $old = (string)$u['email']; $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?'); $st->execute([(int)$u['id']]);
    db()->prepare('REPLACE INTO email_changes (user_id, new_email, tok_old, tok_new, fp, expires_at) VALUES (?,?,?,?,?,?)')->execute([(int)$u['id'], $new, hash('sha256', $o), hash('sha256', $n), ec_fp($old, (string)$st->fetchColumn()), gmdate('Y-m-d H:i:s', time() + EC_HOURS * 3600)]);
    $html = function (string $line, string $tok, string $end): string { $l = site_base() . '/' . url('email_change', ['t' => $tok]);
        return '<div style="font-family:Tahoma,Arial,sans-serif;font-size:15px;line-height:1.8;color:#081510" dir="' . (is_rtl() ? 'rtl' : 'ltr') . '"><p>' . e($line) . '</p><p><a href="' . e($l) . '" style="display:inline-block;background:#078248;color:#fff;padding:10px 20px;border-radius:10px;text-decoration:none">' . e(t('مراجعة الطلب')) . '</a></p><p style="color:#5C6862;font-size:13px">' . e(t('إن لم يعمل الزر فانسخ هذا الرابط:')) . '<br><span dir="ltr">' . e($l) . '</span></p><p style="color:#5C6862;font-size:13px">' . e($end) . '</p></div>'; };
    mail_after_response([$old], t('طلب تغيير بريد الدخول إلى حسابك'), $html(t('طُلب تغيير بريد الدخول إلى حسابك من %1$s إلى %2$s. لا يتغير البريد قبل أن توافق من هنا، وتؤكد من البريد الجديد أيضًا. الرابط صالح %3$s ساعة.', $old, $new, EC_HOURS), $o, t('إن لم تطلب ذلك فافتح الرابط واختر «لم أطلب هذا»، ثم غيّر كلمة مرورك.')));
    mail_after_response([$new], t('تأكيد بريد الدخول الجديد'), $html(t('طُلب استعمال هذا البريد للدخول إلى حساب على المنصة. أكّده من هنا. الرابط صالح %s ساعة.', EC_HOURS), $n, t('إن لم تطلب ذلك فتجاهل الرسالة.')));
}
/** صاحب الرابط: [الطلب، old|new] دون استهلاكه */
function ec_find(string $tok): ?array
{
    if (strlen($tok) !== 64) return null; $h = hash('sha256', $tok);
    return sec_try(function () use ($h) {
        $st = db()->prepare("SELECT c.*, u.email, u.name, u.password_hash ph FROM email_changes c JOIN users u ON u.id = c.user_id WHERE (c.tok_old = ? OR c.tok_new = ?) AND c.expires_at > ? AND COALESCE(u.status, 'active') = 'active'"); $st->execute([$h, $h, gmdate('Y-m-d H:i:s')]); $r = $st->fetch();
        if (!$r || !hash_equals((string)$r['fp'], ec_fp((string)$r['email'], (string)$r['ph']))) return null; unset($r['ph']); $r['side'] = hash_equals((string)$r['tok_old'], $h) ? 'old' : 'new'; return $r;
    }, null) ?: null;
}
function ec_cancel(int $uid): void { db()->prepare('DELETE FROM email_changes WHERE user_id = ?')->execute([$uid]); }
/** wait = بقي البريد الآخر، done = تغيّر، taken = صار البريد لحساب آخر، gone = لم يعد الطلب قائمًا */
function ec_confirm(array $r): string
{
    $pdo = db(); $uid = (int)$r['user_id']; $col = $r['side'] === 'old' ? 'ok_old' : 'ok_new'; $out = 'gone'; $now = gmdate('Y-m-d H:i:s');
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM email_changes WHERE user_id = ? FOR UPDATE'); $st->execute([$uid]); $c = $st->fetch();
        if ($c && $c['tok_' . $r['side']] === $r['tok_' . $r['side']] && $c['expires_at'] > $now) {
            $pdo->prepare("UPDATE email_changes SET $col = COALESCE($col, ?) WHERE user_id = ?")->execute([$now, $uid]); $c[$col] = $now; $out = 'wait';
            if ($c['ok_old'] && $c['ok_new']) {
                $q = $pdo->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ?'); $q->execute([$c['new_email'], $uid]);
                if ($q->fetchColumn()) $out = 'taken'; else {
                    $pdo->prepare('UPDATE users SET email = ? WHERE id = ?')->execute([$c['new_email'], $uid]); $out = 'done';
                    $pdo->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$uid]); // روابط وصلت إلى البريد القديم لا تبقى صالحة
                    $pdo->prepare("INSERT INTO activity_log (user_id, action, details) VALUES (?, 'account.email', ?)")->execute([$uid, $r['email'] . ' -> ' . $c['new_email']]);
                }
                $pdo->prepare('DELETE FROM email_changes WHERE user_id = ?')->execute([$uid]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log('email change: ' . $e->getMessage()); if ((string)$e->getCode() === '23000') return 'taken'; throw $e; }
    if ($out === 'done') {
        sec_try(function () use ($uid) { db()->prepare('DELETE FROM login_links WHERE user_id = ?')->execute([$uid]); }); if ((int)(current_user()['id'] ?? 0) === $uid) device_remember((string)$r['new_email']);
        foreach ([$r['email'], $r['new_email']] as $m) sec_mail(['email' => $m], t('تغيّر بريد الدخول إلى حسابك'), t('صار بريد الدخول إلى حسابك %s. إن لم تكن أنت من غيّره فتواصل مع إدارة المنصة فورًا.', $r['new_email']));
    }
    return $out;
}

/** حذف بيانات الأمان مع حذف الحساب */
function sec_forget(int $uid): void { foreach (['user_sessions', 'user_2fa', 'login_links', 'email_changes'] as $tb) sec_try(function () use ($tb, $uid) { db()->prepare("DELETE FROM $tb WHERE user_id = ?")->execute([$uid]); }); }

/* ---------- إتمام الدخول ---------- */

/** آخر خطوة في كل دخول: جلسة جديدة، والجهاز، والسجل */
function login_finish(int $uid, string $email): void
{
    throttle_clear('acc', $email); $newDev = !device_known($email); // قبل حفظ الجهاز
    session_login($uid); device_remember($email); sess_open($uid);
    if ($newDev) login_new_device($uid);
    try {
        db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$uid]);
        db()->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, 'login')")->execute([$uid]); // مباشرة بالمعرّف: current_user() محفوظ من قبل الدخول
    } catch (Throwable $e) { error_log('login log: ' . $e->getMessage()); }
}

/** دخول من جهاز لم يُستخدم من قبل: سطر في سجل الحساب، ورسالة لصاحبه إن كان بريد المنصة معدًّا. أول دخول للحساب لا يُنبَّه إليه */
function login_new_device(int $uid): void
{
    try {
        $st = db()->prepare('SELECT email, last_login_at FROM users WHERE id = ?'); $st->execute([$uid]); $u = $st->fetch(); if (!$u || empty($u['last_login_at'])) return;
        $dev = ua_label((string)($_SERVER['HTTP_USER_AGENT'] ?? ''))[0];
        db()->prepare("INSERT INTO activity_log (user_id, action, details) VALUES (?, 'security.new_device', ?)")->execute([$uid, mb_substr($dev, 0, 120)]);
        $k = $uid . '|' . (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (!smtp_platform_config() || throttle_count('ndm', $k, 1440) > 0 || throttle_count('ndu', (string)$uid, 1440) >= 5) return; // رسالة واحدة لكل جهاز في اليوم، وخمس على الأكثر للحساب
        throttle_hit('ndm', $k); throttle_hit('ndu', (string)$uid);
        sec_mail($u, t('دخول إلى حسابك من جهاز جديد'), t('سُجّل دخول إلى حسابك من جهاز لم تستخدمه من قبل: %s، في %s (بتوقيت %s). إن كنت أنت فلا يلزمك شيء. وإن لم تكن أنت فغيّر كلمة مرورك الآن، ثم أنهِ الأجهزة الأخرى من صفحة حسابي.', $dev, (new DateTime('now', new DateTimeZone(site_timezone())))->format('d/m/Y H:i'), site_timezone()));
    } catch (Throwable $e) { error_log('new device: ' . $e->getMessage()); }
}

/* ---------- رابط الدخول بالبريد ---------- */

const LL_MIN = 15;
/** متاح فقط إن فعّله مدير المنصة وكان بريد المنصة معدًّا */
function ll_on(): bool { return setting('login_link', '0') === '1' && smtp_platform_config() !== null; }
function ll_table(): void
{
    if (sec_try(function () { db()->query('SELECT 1 FROM login_links LIMIT 1'); return true; }, false)) return;
    db()->exec('CREATE TABLE IF NOT EXISTS login_links (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, tok CHAR(64) NOT NULL, fp CHAR(64) NOT NULL, expires_at DATETIME NOT NULL, used_at DATETIME NULL, UNIQUE KEY tok (tok), KEY u (user_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
}
function ll_send(array $u): void
{
    if (site_base() === '') { error_log('login link: site_base is empty'); return; }
    ll_table(); $n = time(); $tok = bin2hex(random_bytes(32));
    db()->prepare('DELETE FROM login_links WHERE expires_at < ?')->execute([gmdate('Y-m-d H:i:s', $n - 86400)]);
    db()->prepare('INSERT INTO login_links (user_id, tok, fp, expires_at) VALUES (?,?,?,?)')->execute([(int)$u['id'], hash('sha256', $tok), hash('sha256', (string)$u['password_hash']), gmdate('Y-m-d H:i:s', $n + LL_MIN * 60)]);
    db()->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, 'security.login_link')")->execute([(int)$u['id']]);
    $l = site_base() . '/' . url('login', ['lt' => $tok]);
    send_mail((string)$u['email'], t('رابط الدخول إلى حسابك'), '<div style="font-family:Tahoma,Arial,sans-serif;font-size:15px;line-height:1.8;color:#081510" dir="' . (is_rtl() ? 'rtl' : 'ltr') . '"><p>' . e(t('اضغط الزر للدخول إلى حسابك دون كلمة مرور. الرابط صالح %s دقيقة ولمرة واحدة.', LL_MIN)) . '</p>'
        . '<p><a href="' . e($l) . '" style="display:inline-block;background:#078248;color:#fff;padding:10px 20px;border-radius:10px;text-decoration:none">' . e(t('سجّل دخولك')) . '</a></p><p style="color:#5C6862;font-size:13px">' . e(t('إن لم يعمل الزر فانسخ هذا الرابط:')) . '<br><span dir="ltr">' . e($l) . '</span></p>'
        . '<p style="color:#5C6862;font-size:13px">' . e(t('لا ترسل هذا الرابط إلى أحد. إن لم تطلبه فتجاهل الرسالة.')) . '</p></div>', smtp_platform_config());
}
/** صاحب رابط صالح، دون استهلاكه */
function ll_user(string $tok): ?array
{
    if (strlen($tok) !== 64) return null;
    return sec_try(function () use ($tok) {
        $st = db()->prepare("SELECT l.id lid, l.fp, u.id, u.email, u.password_hash, u.role FROM login_links l JOIN users u ON u.id = l.user_id WHERE l.tok = ? AND l.used_at IS NULL AND l.expires_at > ? AND COALESCE(u.status, 'active') = 'active'"); $st->execute([hash('sha256', $tok), gmdate('Y-m-d H:i:s')]); $r = $st->fetch();
        return $r && hash_equals((string)$r['fp'], hash('sha256', (string)$r['password_hash'])) ? $r : null; // تغيير كلمة المرور يبطل الروابط السابقة
    }, null) ?: null;
}
function ll_use(array $r): bool
{
    $n = gmdate('Y-m-d H:i:s'); $st = db()->prepare('UPDATE login_links SET used_at = ? WHERE id = ? AND used_at IS NULL AND expires_at > ?'); $st->execute([$n, (int)$r['lid'], $n]); if ($st->rowCount() !== 1) return false;
    db()->prepare('UPDATE login_links SET used_at = ? WHERE user_id = ? AND used_at IS NULL')->execute([$n, (int)$r['id']]); return true;
}

/* ---------- التحقق بخطوتين ---------- */

function b32_enc(string $s): string
{
    $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; foreach (str_split($s) as $c) $bits .= sprintf('%08b', ord($c));
    $o = ''; foreach (str_split($bits, 5) as $x) $o .= $a[bindec(str_pad($x, 5, '0'))]; return $o;
}
function b32_dec(string $s): string
{
    $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; foreach (str_split(strtoupper((string)preg_replace('/[\s=-]/', '', $s))) as $c) { $i = $c === '' ? false : strpos($a, $c); if ($i === false) return ''; $bits .= sprintf('%05b', $i); }
    $o = ''; foreach (str_split($bits, 8) as $x) if (strlen($x) === 8) $o .= chr(bindec($x)); return $o;
}
function totp_at(string $key, int $step, int $digits = 6): string
{
    $h = hash_hmac('sha1', pack('J', $step), $key, true); $p = ord($h[19]) & 15;
    return str_pad((string)(((unpack('N', substr($h, $p, 4))[1]) & 0x7fffffff) % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
}
/** الخطوة الزمنية التي يطابقها الرمز (الحالية أو السابقة أو التالية)، أو 0 */
function totp_match(string $b32, string $code, ?int $now = null): int
{
    $k = b32_dec($b32); if (strlen($k) < 16 || !preg_match('/^\d{6}$/', $code)) return 0;
    $s = intdiv($now ?? time(), 30); $hit = 0; foreach ([$s - 1, $s, $s + 1] as $x) if (hash_equals(totp_at($k, $x), $code)) $hit = $x;
    return $hit;
}
/** أرقام عربية وفراغات وشرطات تُقبل كما يكتبها المستخدم */
function tfa_clean(string $s): string
{
    $s = strtr($s, array_combine(['٠','١','٢','٣','٤','٥','٦','٧','٨','٩','۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'], array_map('strval', array_merge(range(0, 9), range(0, 9)))));
    return strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', $s));
}
function tfa_row(int $uid): ?array { return sec_try(function () use ($uid) { $st = db()->prepare('SELECT * FROM user_2fa WHERE user_id = ?'); $st->execute([$uid]); return $st->fetch() ?: null; }); }
function tfa_on(int $uid): bool { return tfa_row($uid) !== null; }
/** ربط التطبيق يعني الدخول بكلمة المرور أو برمزه، أيهما شاء. الاثنان معًا فقط لمن طلب ذلك من «حسابي» (app_login = 0) */
function tfa_both(int $uid): bool { $r = tfa_row($uid); return $r !== null && empty($r['app_login']); }
/** لكل الأعضاء، عدا حسابات أنشأها ربط الشركات: دخولها من نظام شركتها يتوقف مع الخطوة الثانية */
function tfa_allowed(array $u): bool
{
    if (defined('DEMO_MODE') && DEMO_MODE) return false;
    return ($u['role'] ?? '') === 'admin' || !xl_made((int)$u['id']) || tfa_on((int)$u['id']);
}
/* إلزام الشركة فريقها بالتحقق بخطوتين: المالك يفعّله بمهلة، وبعدها لا تُفتح الشركة لمن يكفيه أحدهما للدخول */
const TFA_GRACE = [3, 7, 14, 30];
/** [until => وقت انتهاء المهلة]، أو null حين لا يوجد إلزام */
function tfa_ws(int $wid): ?array { $j = json_decode((string)setting('tfa_ws_' . $wid, ''), true); return is_array($j) && !empty($j['until']) ? $j : null; }
/** ما يلزم هذا المستخدم في الشركة المفتوحة: null = لا شيء، وإلا [until، late] */
function tfa_need(): ?array
{
    $u = current_user(); $w = current_workspace(); if (!$u || !$w || !empty($_SESSION['impersonator']) || (is_admin() && !empty($_SESSION['admin_enter'][(int)$w['id']]))) return null;
    if (!($r = tfa_ws((int)$w['id'])) || !tfa_allowed($u) || tfa_both((int)$u['id'])) return null;
    return ['until' => (int)$r['until'], 'late' => time() >= (int)$r['until']];
}
/** اسم أول شركة تُلزم هذا العضو، فلا يوقف التحقق وهو مطلوب منه */
function tfa_forced(int $uid): ?string
{
    return sec_try(function () use ($uid) { $st = db()->prepare("SELECT w.id, w.name FROM workspace_users wu JOIN workspaces w ON w.id = wu.workspace_id WHERE wu.user_id = ? AND wu.status = 'active'"); $st->execute([$uid]);
        foreach ($st->fetchAll() as $w) if (tfa_ws((int)$w['id'])) return (string)$w['name']; return null; });
}
/** أعضاء الشركة الذين لم يفعّلوا التحقق بخطوتين [الاسم]. من دخوله من نظام شركته خارج الإلزام */
function tfa_missing(int $wid): array { $o = []; foreach (ws_members($wid) as $id => $n) if (!tfa_both($id) && !xl_made($id)) $o[$id] = $n; return $o; }

function tfa_code_hash(int $uid, string $c): string { return hash('sha256', 'rc|' . $uid . '|' . $c); }
/** ثمانية رموز احتياطية جديدة: [نصوص تُعرض مرة واحدة، بصماتها] */
function tfa_new_codes(int $uid): array
{
    $t = []; $h = []; for ($i = 0; $i < 8; $i++) { $c = substr(b32_enc(random_bytes(10)), 0, 12); $t[] = implode('-', str_split($c, 4)); $h[] = tfa_code_hash($uid, $c); }
    return [$t, $h];
}
/** عمود «الدخول بالرمز وحده» يُضاف عند أول حاجة إليه. من فعّل التحقق قبله يبقى عنده متوقفًا */
function tfa_col(): void
{
    $has = function () { return (bool)db()->query("SHOW COLUMNS FROM user_2fa LIKE 'app_login'")->fetch(); };
    if ($has()) return; $l = db()->query("SELECT GET_LOCK('user_2fa_col', 10)"); $l->fetchColumn();
    try { if (!$has()) db()->exec('ALTER TABLE user_2fa ADD COLUMN app_login TINYINT(1) NOT NULL DEFAULT 0'); } finally { $l = db()->query("SELECT RELEASE_LOCK('user_2fa_col')"); $l->fetchColumn(); }
}
function tfa_enable(int $uid, string $secret, int $step, bool $app = false): array
{
    if (!sec_try(function () { db()->query('SELECT 1 FROM user_2fa LIMIT 1'); return true; }, false))
        db()->exec('CREATE TABLE IF NOT EXISTS user_2fa (user_id INT UNSIGNED PRIMARY KEY, secret TEXT NOT NULL, last_step BIGINT NOT NULL DEFAULT 0, codes TEXT NOT NULL, created_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    [$t, $h] = tfa_new_codes($uid); tfa_col();
    db()->prepare('INSERT INTO user_2fa (user_id, secret, last_step, codes, created_at, app_login) VALUES (?,?,?,?,?,?)')->execute([$uid, encrypt_secret($secret), $step, json_encode($h), gmdate('Y-m-d H:i:s'), (int)$app]);
    return $t;
}
function tfa_disable(int $uid): bool { return (bool)sec_try(function () use ($uid) { $st = db()->prepare('DELETE FROM user_2fa WHERE user_id = ?'); $st->execute([$uid]); return $st->rowCount() > 0; }, false); }

/**
 * يتحقق من رمز التطبيق أو رمز احتياطي ويستهلكه. يرجع 'app' أو 'code' عند النجاح، وإلا null مع سبب في $err.
 * الحد على الحساب لا على العنوان. جهاز دخل منه صاحب الحساب من قبل له عدّاد مستقل، فلا يقفله غيره.
 */
function tfa_verify(int $uid, string $email, string $raw, ?string &$err = null): ?string
{
    $key = $uid . '|' . (device_known($email) ? 'k' : 'n');
    if (throttle_count('tfa', $key, 15) >= 5 || throttle_count('tfa', $key, 1440) >= 25) { $err = t('محاولات كثيرة برمز خاطئ. انتظر 15 دقيقة ثم حاول مرة أخرى.'); return null; }
    $row = tfa_row($uid); $c = tfa_clean($raw); $ok = null;
    if ($row) {
        if (strlen($c) === 6 && ctype_digit($c)) {
            if (tfa_take($uid, $row, $c)) $ok = 'app';
        } elseif (strlen($c) === 12) {
            $old = (string)$row['codes']; $l = (array)json_decode($old, true); $h = tfa_code_hash($uid, $c); $left = array_values(array_filter($l, function ($x) use ($h) { return !hash_equals((string)$x, $h); }));
            if (count($left) < count($l)) { $st = db()->prepare('UPDATE user_2fa SET codes = ? WHERE user_id = ? AND codes = ?'); $st->execute([json_encode($left), $uid, $old]); if ($st->rowCount() === 1) $ok = 'code'; }
        }
    }
    if ($ok) { throttle_clear('tfa', $key); return $ok; }
    throttle_hit('tfa', $key); $err = t('الرمز غير صحيح أو استُخدم من قبل. اكتب الرمز الظاهر الآن في التطبيق.'); return null;
}
/** رمز التطبيق يطابق الآن ولم يُستخدم: يُستهلك فورًا، ولو وصل طلبان معًا نجح واحد */
function tfa_take(int $uid, array $row, string $c): bool
{
    $sec = ''; try { $sec = decrypt_secret((string)$row['secret']); } catch (Throwable $e) { error_log('tfa: ' . $e->getMessage()); }
    if ($sec === '' || !($s = totp_match($sec, $c))) return false;
    $st = db()->prepare('UPDATE user_2fa SET last_step = ? WHERE user_id = ? AND last_step < ?'); $st->execute([$s, $uid, $s]); return $st->rowCount() === 1;
}
const APP_IN_MIN = 15;
/**
 * الدخول بالبريد ورمز التطبيق دون كلمة مرور، لمن اختاره في حسابه. رسالة واحدة لكل أسباب الرفض: لا تكشف من له حساب.
 * الحد على البريد المكتوب ولو لم يكن مسجّلًا، وله عدّاد مستقل فلا يقفل الدخول بكلمة المرور.
 */
function tfa_direct(string $email, string $raw, bool $maint, ?string &$err = null): ?array
{
    $pdo = db(); $key = $email . '|' . (device_known($email) ? 'k' : 'n');
    if (too_many_attempts($pdo) || throttle_count('apl', $key, 15) >= 5 || throttle_count('apl', $key, 1440) >= 15) { $err = t('محاولات كثيرة. انتظر 15 دقيقة ثم حاول مرة أخرى، أو استخدم «نسيت كلمة المرور؟».'); return null; }
    throttle_hit('apl', $key); // تُحسب قبل الفحص: طلبات متزامنة لا تتجاوز الحد
    $st = $pdo->prepare('SELECT id, email, role, status FROM users WHERE email = ?'); $st->execute([$email]); $u = $st->fetch() ?: null;
    $row = $u ? tfa_row((int)$u['id']) : null; $c = tfa_clean($raw);
    if ($u && $row && !empty($row['app_login']) && ($u['status'] ?? 'active') === 'active' && (!$maint || $u['role'] === 'admin') && tfa_take((int)$u['id'], $row, $c)) { throttle_clear('apl', $key); return $u; }
    record_failed_attempt($pdo); $err = t('تعذّر الدخول. تأكد من البريد ومن الرمز الظاهر الآن في التطبيق. هذه الطريقة تعمل لمن فعّلها من صفحة «حسابي» فقط.'); return null;
}
/** دخل بالرمز وحده قبل قليل: يختار كلمة مرور جديدة دون الحالية التي نسيها */
function app_in(int $uid): bool { $a = (array)($_SESSION['app_in'] ?? []); return $a && (int)$a['uid'] === $uid && time() - (int)$a['at'] < APP_IN_MIN * 60; }
/* دعوة حساب مسجّل: تُقبل من رابطها المرسل إلى بريده. الرابط يخص شركة وحسابًا وبريدًا بعينها، ولا يعمل إلا والحساب نفسه داخل */
function inv_sig(int $wid, int $uid, string $email, int $exp): string { return substr(hash_hmac('sha256', implode('|', ['inv', $wid, $uid, strtolower($email), $exp]), app_key()), 0, 40); }
function inv_link(int $wid, int $uid, string $email, string $base): string
{
    $exp = time() + 30 * 86400; return $base . '/' . url('workspaces', ['iv' => $wid . '-' . $exp . '-' . inv_sig($wid, $uid, $email, $exp)]);
}
/** يفتح الرابط لصاحب الجلسة: رقم الشركة، أو 0 */
function inv_open(string $iv, array $u): int
{
    if (!preg_match('/^(\d{1,10})-(\d{1,11})-([a-f0-9]{40})$/', $iv, $m) || (int)$m[2] < time() || !hash_equals(inv_sig((int)$m[1], (int)$u['id'], (string)$u['email'], (int)$m[2]), $m[3])) return 0;
    $_SESSION['inv_ok'][(int)$m[1]] = $u['id'] . '|' . strtolower((string)$u['email']); return (int)$m[1];
}
function inv_ok(int $wid, array $u): bool { return hash_equals($u['id'] . '|' . strtolower((string)$u['email']), (string)($_SESSION['inv_ok'][$wid] ?? '')); }
/** يرسل الرابط إلى بريد الحساب نفسه. العنوان من الإعدادات لا من الطلب */
function inv_send(int $wid, array $u, string $ws): bool
{
    if (site_base() === '' || throttle_count('inv', (string)$u['id'], 60) >= 5) return false;
    throttle_hit('inv', (string)$u['id']);
    try {
        send_mail((string)$u['email'], t('دعوة للانضمام إلى %s', $ws), '<div dir="' . (is_rtl() ? 'rtl' : 'ltr') . '" style="font-family:Tahoma,Arial,sans-serif;font-size:15px;line-height:1.8;color:#1f2937"><p>' . e(t('افتح الرابط لتأكيد بريدك، ثم اقبل دعوة شركة %s. إن لم تكن أنت من طلبه فتجاهل الرسالة.', $ws)) . '</p><p><a href="' . e(inv_link($wid, (int)$u['id'], (string)$u['email'], site_base())) . '" style="display:inline-block;background:#111827;color:#ffffff;border-radius:10px;padding:10px 18px;text-decoration:none">' . e(t('عرض الدعوة')) . '</a></p></div>', smtp_platform_config());
        return true;
    } catch (Throwable $e) { error_log('invite mail: ' . $e->getMessage()); return false; }
}
/** بريد لصاحب الحساب عند تغيير إعداد أمني */
function sec_mail(array $u, string $sub, string $line): void
{
    mail_after_response([(string)$u['email']], $sub, '<div dir="' . (is_rtl() ? 'rtl' : 'ltr') . '" style="font-family:Tahoma,Arial,sans-serif;font-size:15px;line-height:1.8;color:#1f2937"><p>' . e($line) . '</p></div>');
}
