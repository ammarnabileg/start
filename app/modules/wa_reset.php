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
    $o = array_merge($st->fetchAll(PDO::FETCH_COLUMN), wr_saved($uid));
    if (function_exists('uc_wa_mine')) foreach (uc_wa_mine($uid) as $x) $o[] = $x['number'];
    return array_values(array_unique(array_filter(array_map(function ($n) { return preg_replace('/\D+/', '', (string)$n); }, $o), function ($n) { return strlen($n) >= 8; })));
}

/** كود جديد لهذا البريد. البريد غير المسجّل يأخذ كودًا أيضًا بلا حساب */
function wr_new(string $email): string
{
    $st = db()->prepare("SELECT id FROM users WHERE email = ? AND COALESCE(status, 'active') = 'active'"); $st->execute([$email]);
    return wr_code('RST', (int)$st->fetchColumn());
}
/** RST = استعادة كلمة المرور، LNK = ربط رقم المستخدم بحسابه */
function wr_code(string $kind, int $uid): string
{
    $pdo = db(); $pdo->exec('DELETE FROM wa_resets WHERE expires_at < NOW() - INTERVAL 1 DAY');
    for ($i = 0; $i < 5; $i++) {
        $code = $kind . '-' . random_int(10000000, 99999999);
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
    if (!preg_match('/(RST|LNK)\s*-?\s*(\d{8})(?!\d)/i', $text, $m)) return false;
    $kind = strtoupper($m[1]); $code = $kind . '-' . $m[2]; $pdo = db();
    if (throttle_count('wr', $phone, 60) >= 8) return true; // تخمين الأكواد
    throttle_hit('wr', $phone);
    $st = $pdo->prepare("SELECT r.code, r.user_id, u.name FROM wa_resets r LEFT JOIN users u ON u.id = r.user_id AND COALESCE(u.status, 'active') = 'active' WHERE r.code = ? AND r.state IN ('wait', 'nomatch', 'fail') AND r.expires_at > NOW()");
    $st->execute([$code]); $r = $st->fetch(); $uid = (int)($r['user_id'] ?? 0);
    if ($kind === 'LNK') { if ($r && $uid && $r['name'] !== null) wr_link($phone, $code, $uid, (string)$r['name']); return true; } // كود خاطئ: صمت، والصفحة تخبر صاحبها بانتهائه
    if (!$r) { // كود خاطئ أو منتهٍ: نردّ على المربوط فقط
        if (wa_agent_links_phone($phone)) wa_agent_send($phone, "كود الاستعادة غير صحيح أو انتهت صلاحيته. اطلب كودًا جديدًا من صفحة «نسيت كلمة المرور».\n\nThis reset code is wrong or has expired. Request a new one from the “Forgot password” page.");
        return true;
    }
    if (!$uid || $r['name'] === null || xl_made($uid) || !in_array($phone, wr_user_phones($uid), true)) { // لا نردّ على رقم غير مربوط، والصفحة تخبر صاحبها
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

/* ---------- خطوة ربط واتساب بعد الدخول ---------- */
function wr_saved(int $uid): array { $st = db()->prepare('SELECT phone FROM user_phones WHERE user_id = ? ORDER BY created_at'); $st->execute([$uid]); return $st->fetchAll(PDO::FETCH_COLUMN); }

/** وصل كود الربط من الرقم نفسه: هذا إثبات الملكية. يُحفظ للحساب، ويُربط بوكيل واتساب في شركته للقراءة فقط */
function wr_link(string $phone, string $code, int $uid, string $name): void
{
    $pdo = db();
    $up = $pdo->prepare("UPDATE wa_resets SET state = 'sent' WHERE code = ? AND state <> 'sent'"); $up->execute([$code]); if (!$up->rowCount()) return;
    $pdo->prepare('INSERT IGNORE INTO user_phones (user_id, phone) VALUES (?, ?)')->execute([$uid, $phone]);
    $pdo->prepare("INSERT INTO activity_log (user_id, action, details) VALUES (?, 'account.wa_link', ?)")->execute([$uid, '…' . substr($phone, -4)]);
    $ws = '';
    if (!wa_agent_links_phone($phone)) { // الربط القائم وصلاحياته لا يُمسّان
        try {
            $st = $pdo->prepare("SELECT w.* FROM workspace_users wu JOIN workspaces w ON w.id = wu.workspace_id WHERE wu.user_id = ? AND wu.status = 'active' AND COALESCE(w.status, 'active') <> 'deleted' ORDER BY (wu.role = 'owner') DESC, w.id"); $st->execute([$uid]);
            foreach ($st->fetchAll() as $w) if (ws_access_state($w)['ok']) { $c = wa_agent_claim($phone, wa_agent_code_new((int)$w['id'], $uid, 'read')); $ws = (string)($c['workspace'] ?? ''); break; }
        } catch (Throwable $e) { error_log('wa_link: ' . $e->getMessage()); }
    }
    try { wa_agent_send($phone, "✅ مرحبًا {$name}، تم ربط رقمك بحسابك في ungiz.com، ويمكنك الآن استعادة كلمة المرور من واتساب.\nYour number is now linked to your ungiz.com account. You can recover your password from WhatsApp." . ($ws !== '' ? "\n\n*{$ws}*\n" . wa_agent_help() : '')); }
    catch (Throwable $e) { error_log('wa_link send: ' . $e->getMessage()); }
}

/** هل نعرض خطوة الربط لهذا المستخدم؟ مرة واحدة، ولا تعود بعد التخطي */
function wr_step_due(): bool
{
    $u = current_user(); if (!$u || !empty($_SESSION['impersonator']) || !empty($_SESSION['xl']) || !empty($_SESSION['wa_step_ok']) || !wa_agent_ready()) return false;
    $uid = (int)$u['id'];
    if (xl_made($uid) || setting('wa_step_' . $uid, '') !== '' || wr_user_phones($uid)) { $_SESSION['wa_step_ok'] = 1; return false; }
    return true;
}

/** صندوق الكود: إرسال بضغطة، ورمز QR، وحالة تتحدّث وحدها. $msg: الحالة => [النوع، الأيقونة، النص] */
function wr_box(string $code, string $state, string $poll, array $msg): void
{
    $num = wa_agent_cfg()['number']; $wl = 'https://wa.me/' . $num . '?text=' . rawurlencode($code);
    foreach ($msg as $s => $m) echo '<div class="auth-alert auth-alert--' . $m[0] . '" data-wr="' . $s . '" role="status"' . ($state === $s ? '' : ' hidden') . '>' . ui_icon($m[1], 'auth-alert-i') . '<p>' . e($m[2]) . '</p></div>'; ?>
      <div class="auth-wr" data-wr-main<?= in_array($state, ['sent', 'expired'], true) ? ' hidden' : '' ?>>
        <p class="auth-wr-l"><?= e(t('كودك، صالح لمدة 5 ساعات:')) ?></p>
        <p class="auth-wr-code" dir="ltr"><?= e($code) ?></p>
        <a class="btn-primary" href="<?= e($wl) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('أرسل الكود عبر واتساب')) ?></a>
        <p class="auth-wr-l"><?= e(t('أو أرسله بنفسك إلى الرقم:')) ?> <bdi dir="ltr">+<?= e($num) ?></bdi></p>
        <div class="auth-wr-qr" id="wr-qr" data-u="<?= e($wl) ?>" role="img" aria-label="<?= e(t('رمز يفتح واتساب على هاتفك والكود مكتوب فيه')) ?>"></div>
        <p class="auth-wr-w" data-wr="wait"<?= $state === 'wait' ? '' : ' hidden' ?>><i aria-hidden="true"></i><?= e(t('ننتظر رسالتك. ستتحدّث هذه الصفحة وحدها.')) ?></p>
      </div>
      <script src="assets/vendor/qrcode-generator-1.4.4.js?v=<?= asset_v('assets/vendor/qrcode-generator-1.4.4.js') ?>"></script>
      <script<?= csp_nz() ?>>(function () { 'use strict';
        var q = document.getElementById('wr-qr'); try { var r = window.qrcode(0, 'M'); r.addData(q.dataset.u); r.make(); q.innerHTML = r.createSvgTag({ cellSize: 4, margin: 2, scalable: true }); } catch (e) { q.hidden = true; }
        var s = <?= json_encode($state) ?>, end = Date.now() + 36e5, busy = 0, main = document.querySelector('[data-wr-main]');
        function show(n) { s = n; document.querySelectorAll('[data-wr]').forEach(function (x) { x.hidden = x.dataset.wr !== n; }); main.hidden = n === 'sent' || n === 'expired'; }
        function tick() { if (busy || document.hidden || s === 'sent' || s === 'expired' || Date.now() > end) return; busy = 1;
          fetch(<?= json_encode($poll) ?>, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (j.s && j.s !== s) show(j.s); }).catch(function () {}).then(function () { busy = 0; }); }
        setInterval(tick, 5000); document.addEventListener('visibilitychange', tick);
      })();</script>
<?php }
