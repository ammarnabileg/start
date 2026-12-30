<?php
/* نسيت كلمة السر: إيميل فيه رابط إعادة تعيين صالح ساعة واحدة ولمرة واحدة */
if (current_user()) after_login_redirect();

$waOn = wa_agent_ready(); $waCode = $waOn ? (string)($_SESSION['wr_code'] ?? '') : '';
if (isset($_GET['wr'])) { // حالة الكود لصاحب هذه الصفحة وحده
    session_write_close(); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    exit(json_encode(['s' => $waCode === '' ? 'expired' : wr_state($waCode)]));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $waOn && in_str($_POST, 'via', 4) === 'wa') {
    $back = url('forgot', ['via' => 'wa']);
    if (!empty($_POST['again'])) { unset($_SESSION['wr_code']); redirect($back); }
    $email = strtolower(in_str($_POST, 'email', 200));
    if (throttle_count('fp', client_ip(), 60) >= 5) flash('error', t('طلبات كثيرة. انتظر ساعة ثم حاول مرة أخرى.'));
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) flash('error', t('اكتب بريدًا إلكترونيًا صحيحًا.'));
    else { throttle_hit('fp', client_ip()); $_SESSION['wr_code'] = wr_new($email); }
    redirect($back);
}
$via = $waOn && in_str($_GET, 'via', 4) === 'wa';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo = db();
    $email = strtolower(in_str($_POST, 'email', 200));
    if (throttle_count('fp', client_ip(), 60) >= 5) {
        flash('error', t('طلبات كثيرة. انتظر ساعة ثم حاول مرة أخرى.'));
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $_SESSION['login_email'] = $email; flash('error', t('اكتب بريدًا إلكترونيًا صحيحًا.'));
    } else {
        throttle_hit('fp', client_ip()); // عداد خاص بطلبات الاسترجاع (5 في الساعة)
        // حد لكل بريد أيضًا: لا يُغرق أحد صندوق غيره من عناوين مختلفة. الرد لا يتغير حتى لا يكشف شيئًا
        $many = throttle_count('fpm', $email, 60) >= 3; throttle_hit('fpm', $email);
        $st = $pdo->prepare("SELECT id, name, email, status FROM users WHERE email = ?"); $st->execute([$email]); $u = $st->fetch() ?: null;
        // كل العمل بعد وصول الرد: زمن الرد واحد سواء كان البريد مسجّلًا أو لا
        register_shutdown_function(function () use ($u, $many) {
            response_finish();
            if (!$u || $many || ($u['status'] ?? 'active') !== 'active') return;
            if (site_base() === '') { error_log('reset mail: site_base is empty, no link can be built'); return; }
            try {
                $pdo = db(); $tok = bin2hex(random_bytes(32));
                // الروابط السابقة تبقى صالحة حتى تنتهي: إبطالها هنا كان يتيح لأي شخص تعطيل رابط صاحب الحساب. استخدام أحدها يبطل البقية
                $pdo->exec('DELETE FROM password_resets WHERE expires_at < (NOW() - INTERVAL 1 DAY)');
                $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 60 MINUTE))')->execute([(int)$u['id'], hash('sha256', $tok)]);
                $link = site_base() . '/' . url('reset', ['t' => $tok]); // العنوان الموثوق مش Host الطلب
                $html = '<div style="font-family:Tahoma,Arial,sans-serif;font-size:15px;line-height:1.8;color:#081510" dir="' . (is_rtl() ? 'rtl' : 'ltr') . '">'
                    . '<p>' . e(t('مرحبًا %s،', (string)$u['name'])) . '</p>'
                    . '<p>' . e(t('وصلنا طلب لإعادة تعيين كلمة السر لحسابك. اضغط الزر لاختيار كلمة سر جديدة. الرابط صالح لمدة ساعة ولمرة واحدة.')) . '</p>'
                    . '<p><a href="' . e($link) . '" style="display:inline-block;background:#078248;color:#fff;padding:10px 20px;border-radius:10px;text-decoration:none">' . e(t('إعادة تعيين كلمة السر')) . '</a></p>'
                    . '<p style="color:#5C6862;font-size:13px">' . e(t('إن لم يعمل الزر فانسخ هذا الرابط:')) . '<br><span dir="ltr">' . e($link) . '</span></p>'
                    . '<p style="color:#5C6862;font-size:13px">' . e(t('إن لم تطلب ذلك فتجاهل هذه الرسالة، ولن يتغير شيء في حسابك.')) . '</p></div>';
                $pdo->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, 'security.reset_requested')")->execute([(int)$u['id']]);
                send_mail((string)$u['email'], t('إعادة تعيين كلمة السر'), $html, smtp_platform_config());
            } catch (Throwable $e) { error_log('reset mail: ' . $e->getMessage()); }
        });
        $_SESSION['forgot_email'] = $email; // «أعد المحاولة» لا تطلب كتابة البريد من جديد
        $_SESSION['forgot_sent'] = 1; // نفس الرد سواء الإيميل موجود أو لأ
    }
    redirect(url('forgot'));
}
$sent = !empty($_SESSION['forgot_sent']); unset($_SESSION['forgot_sent']);
$pre = (string)($_SESSION['login_email'] ?? $_SESSION['forgot_email'] ?? ''); unset($_SESSION['login_email']);

$tabs = function (bool $wa) use ($waOn) { if (!$waOn) return;
    echo '<nav class="auth-seg" aria-label="' . e(t('طريقة الاستعادة')) . '"><a href="' . e(url('forgot')) . '"' . ($wa ? '' : ' aria-current="page"') . '>' . e(t('البريد الإلكتروني')) . '</a><a href="' . e(url('forgot', ['via' => 'wa'])) . '"' . ($wa ? ' aria-current="page"' : '') . '>' . e(t('واتساب')) . '</a></nav>'; };
if ($via) {
    $ws = $waCode !== '' ? wr_state($waCode) : '';
    auth_page(t('استعادة كلمة المرور عبر واتساب'), function () use ($ws, $waCode, $tabs, $pre) {
        $tabs(true);
        if ($waCode === ''): ?>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="via" value="wa">
        <?= auth_input('email', t('الإيميل'), 'email', $pre, true) ?>
        <button type="submit" class="btn-primary"><?= e(t('أعطني الكود')) ?></button>
      </form>
    <?php else:
        wr_box($waCode, $ws, url('forgot', ['via' => 'wa', 'wr' => 1]), [
            'sent' => ['success', 'check', t('وصل كودك، وأرسلنا إليك على واتساب رابط اختيار كلمة مرور جديدة. الرابط صالح لمدة ساعة.')],
            'nomatch' => ['warn', 'alert', t('وصل الكود من رقم غير مربوط بهذا الحساب، فلم نرسل الرابط. أرسل الكود من رقمك المربوط، أو استخدم البريد الإلكتروني، أو اطلب من مدير المنصة رابطًا لتغيير كلمة المرور.')],
            'fail' => ['error', 'alert', t('وصل كودك، لكن تعذّر إرسال الرابط. أرسل الكود نفسه مرة أخرى.')],
            'expired' => ['warn', 'alert', t('انتهت صلاحية هذا الكود. اطلب كودًا جديدًا.')]]); ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="via" value="wa"><input type="hidden" name="again" value="1"><button type="submit" class="btn-ghost"><?= e(t('كود جديد أو بريد آخر')) ?></button></form>
    <?php endif; ?>
      <p class="auth-alt"><a href="<?= e(url('login')) ?>" class="auth-link"><?= e(t('العودة لتسجيل الدخول')) ?></a></p>
    <?php }, ['sub' => $waCode === '' ? t('اكتب بريدك لتأخذ كودًا، ثم أرسله من رقم واتساب المربوط بحسابك فيصلك رابط اختيار كلمة مرور جديدة.') : t('أرسل الكود من رقم واتساب المربوط بحسابك، وسيصلك الرابط في المحادثة نفسها.')]);
    return;
}

auth_page($sent ? t('تحقّق من بريدك الإلكتروني') : t('نسيت كلمة المرور؟'), function () use ($sent, $tabs, $pre) {
    if ($sent): ?>
      <div class="auth-alert auth-alert--success" role="status"><?= ui_icon('mail', 'auth-alert-i') ?><p><?= e(t('إن كان هذا البريد مسجّلًا لدينا، فستصلك خلال دقائق رسالة فيها رابط لإعادة تعيين كلمة المرور. تفقّد أيضًا مجلد الرسائل غير المرغوبة.')) ?></p></div>
      <a href="<?= e(url('login')) ?>" class="btn-ghost"><?= e(t('العودة لتسجيل الدخول')) ?></a>
      <p class="auth-alt"><a href="<?= e(url('forgot')) ?>" class="auth-link"><?= e(t('لم تصل الرسالة؟ أعد المحاولة')) ?></a></p>
    <?php else: $tabs(false); ?>
      <form method="post">
        <?= csrf_field() ?>
        <?= auth_input('email', t('الإيميل'), 'email', $pre, true) ?>
        <button type="submit" class="btn-primary"><?= e(t('أرسل رابط إعادة التعيين')) ?></button>
      </form>
      <?php if (!(defined('DEMO_MODE') && DEMO_MODE)): ?><p class="auth-alt"><a href="<?= e(url('login', ['via' => 'app'])) ?>" class="auth-link"><?= e(t('الدخول برمز Microsoft Authenticator')) ?></a></p><?php endif; ?>
      <p class="auth-alt"><a href="<?= e(url('login')) ?>" class="auth-link"><?= e(t('العودة لتسجيل الدخول')) ?></a></p>
    <?php endif;
}, ['sub' => $sent ? '' : t('أدخل بريدك الإلكتروني وسنرسل إليك رابطًا لاختيار كلمة مرور جديدة.')]);
