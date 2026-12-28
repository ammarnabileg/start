<?php
/**
 * استعادة كلمة المرور عبر واتساب: الصفحة تعطي كودًا، ويرسله صاحب الحساب إلى رقم المنصة، فيصله رابط اختيار كلمة مرور جديدة.
 * الرابط لا يُرسل إلا إلى رقم ثبتت ملكيته من قبل وهو مربوط بالحساب نفسه: وإلا كان أي شخص يكتب بريد غيره ويرسل الكود من هاتفه.
 * النتيجة واحدة للبريد غير المسجّل وللرقم غير المربوط، حتى لا تكشف الصفحة من لديه حساب.
 */
const WR_HOURS = 5;

/** أرقام أثبت المستخدم ملكيتها: ربطها بوكيل واتساب بكود، أو ربط جلستها من «حسابي» */
function wr_user_phones(int $uid): array
{
    wa_agent_tables();
    $st = db()->prepare('SELECT DISTINCT phone FROM wa_agent_links WHERE user_id = ?'); $st->execute([$uid]);
    $o = $st->fetchAll(PDO::FETCH_COLUMN);
    if (function_exists('uc_wa_mine')) foreach (uc_wa_mine($uid) as $x) $o[] = $x['number'];
    return array_values(array_unique(array_filter(array_map(function ($n) { return preg_replace('/\D+/', '', (string)$n); }, $o), function ($n) { return strlen($n) >= 8; })));
}

/** كود جديد لهذا البريد. البريد غير المسجّل يأخذ كودًا أيضًا بلا حساب */
function wr_new(string $email): string
{
    $pdo = db(); $pdo->exec('DELETE FROM wa_resets WHERE expires_at < NOW() - INTERVAL 1 DAY');
    $st = $pdo->prepare("SELECT id FROM users WHERE email = ? AND COALESCE(status, 'active') = 'active'"); $st->execute([$email]); $uid = (int)$st->fetchColumn();
    for ($i = 0; $i < 5; $i++) {
        $code = 'RST-' . random_int(10000000, 99999999);
        try { $pdo->prepare('INSERT INTO wa_resets (code, user_id, expires_at) VALUES (?, ?, NOW() + INTERVAL ' . WR_HOURS . ' HOUR)')->execute([$code, $uid ?: null]); return $code; }
        catch (PDOException $e) { if ((string)$e->getCode() !== '23000') throw $e; }
    }
    throw new RuntimeException('wa_reset: no free code');
}

/** حالة الكود لصاحب الصفحة: wait | sent | nomatch | fail | expired */
function wr_state(string $code): string
{
    $st = db()->prepare('SELECT state, expires_at > NOW() ok FROM wa_resets WHERE code = ?'); $st->execute([$code]); $r = $st->fetch();
    if (!$r || ($r['state'] === 'wait' && !(int)$r['ok'])) return 'expired';
    return (string)$r['state'];
}

/** كود استعادة في رسالة واردة؟ true = عولجت الرسالة ولا يكمل الوكيل */
function wr_handle(string $phone, string $text): bool
{
    $text = strtr($text, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
    if (!preg_match('/RST\s*-?\s*(\d{8})(?!\d)/i', $text, $m)) return false;
    $code = 'RST-' . $m[1]; $pdo = db();
    if (throttle_count('wr', $phone, 60) >= 8) return true; // تخمين الأكواد
    throttle_hit('wr', $phone);
    $st = $pdo->prepare("SELECT r.code, r.user_id, u.name FROM wa_resets r LEFT JOIN users u ON u.id = r.user_id AND COALESCE(u.status, 'active') = 'active' WHERE r.code = ? AND r.state IN ('wait', 'nomatch', 'fail') AND r.expires_at > NOW()");
    $st->execute([$code]); $r = $st->fetch(); $uid = (int)($r['user_id'] ?? 0);
    if (!$r) { // كود خاطئ أو منتهٍ: نردّ على المربوط فقط
        if (wa_agent_links_phone($phone)) wa_agent_send($phone, "كود الاستعادة غير صحيح أو انتهت صلاحيته. اطلب كودًا جديدًا من صفحة «نسيت كلمة المرور».\n\nThis reset code is wrong or has expired. Request a new one from the “Forgot password” page.");
        return true;
    }
    if (!$uid || $r['name'] === null || !in_array($phone, wr_user_phones($uid), true)) { // لا نردّ على رقم غير مربوط، والصفحة تخبر صاحبها
        $pdo->prepare("UPDATE wa_resets SET state = 'nomatch' WHERE code = ? AND state <> 'sent'")->execute([$code]); return true;
    }
    $up = $pdo->prepare("UPDATE wa_resets SET state = 'sent' WHERE code = ? AND state <> 'sent'"); $up->execute([$code]);
    if (!$up->rowCount()) return true; // رسالة مكررة: رابط واحد لكل كود
    $tok = bin2hex(random_bytes(32)); $h = hash('sha256', $tok);
    $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 60 MINUTE))')->execute([$uid, $h]);
    $link = clean_url((site_base() ?: base_url()) . '/index.php?p=reset&t=' . $tok);
    try {
        wa_agent_send($phone, "🔐 مرحبًا {$r['name']}، اختر كلمة مرور جديدة من هذا الرابط. يعمل مرة واحدة خلال ساعة:\nChoose a new password with this link. It works once, within one hour:\n\n{$link}\n\nإن لم تطلب ذلك فتجاهل الرسالة، ولن يتغير شيء.\nIf you didn't ask for this, ignore it. Nothing will change.", 'agent', '🔐 أُرسل رابط استعادة كلمة المرور');
        $pdo->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, 'security.reset_requested')")->execute([$uid]);
    } catch (Throwable $e) {
        error_log('wa_reset: ' . $e->getMessage());
        $pdo->prepare('DELETE FROM password_resets WHERE token_hash = ?')->execute([$h]); $pdo->prepare("UPDATE wa_resets SET state = 'fail' WHERE code = ?")->execute([$code]);
    }
    return true;
}
