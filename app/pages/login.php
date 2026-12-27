<?php
if (current_user()) {
    after_login_redirect();
}

$maint = setting('maintenance', '0') === '1';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo = db();
    $email = strtolower(in_str($_POST, 'email', 190));
    $pass = in_pass('password');
    $_SESSION['login_email'] = $email; // إعادة عرض البريد بعد التحويل
    // حدّان: لكل عنوان إنترنت، ولكل بريد مهما تغيرت العناوين. جهاز دخل منه صاحب الحساب من قبل لا يقفله الغرباء
    $blocked = too_many_attempts($pdo) || (!device_known($email) && throttle_count('acc', $email, 15) >= 10);
    if ($blocked) {
        if (throttle_count('blk', $email . client_ip(), 60) === 0) {
            throttle_hit('blk', $email . client_ip());
            try { $pdo->prepare("INSERT INTO activity_log (user_id, action) SELECT id, 'security.login_blocked' FROM users WHERE email = ?")->execute([$email]); } catch (Throwable $e) {}
        }
        flash('error', t('محاولات كتير غلط. استنى 15 دقيقة وجرب تاني.'));
    } else {
        $st = $pdo->prepare("SELECT id, email, password_hash, role, status FROM users WHERE email = ?");
        $st->execute([$email]);
        $u = $st->fetch() ?: null;
        if (!password_check($u, $pass)) {
            record_failed_attempt($pdo); throttle_hit('acc', $email);
            flash('error', t('الإيميل أو كلمة السر غلط.'));
        } elseif (($u['status'] ?? 'active') !== 'active') {
            flash('error', t('الحساب ده موقوف. كلم مدير النظام.'));
        } elseif ($maint && $u['role'] !== 'admin') {
            flash('error', (string)setting('maintenance_message', '') ?: t('المنصة في وضع الصيانة دلوقتي. جرب بعد شوية.'));
        } else {
            clear_attempts($pdo); throttle_clear('acc', $email);
            if (password_needs_rehash((string)$u['password_hash'], PASSWORD_DEFAULT)) {
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ? AND password_hash = ?')->execute([password_hash($pass, PASSWORD_DEFAULT), $u['id'], $u['password_hash']]);
            }
            session_login((int)$u['id']); device_remember($email);
            try {
                $pdo->prepare("UPDATE users SET last_login_at = NOW() WHERE id = ?")->execute([$u['id']]);
                // مباشرة بالـ id، لأن current_user() متخزن قبل الدخول
                $pdo->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, 'login')")->execute([$u['id']]);
            } catch (Throwable $e) { error_log('login log: ' . $e->getMessage()); } // تعذّر السجل لا يمنع الدخول
            after_login_redirect();
        }
    }
    redirect(url('login')); // تحديث الصفحة بعد الخطأ لا يعيد إرسال كلمة المرور ولا يُحسب محاولة جديدة
}

$email = (string)($_SESSION['login_email'] ?? ''); unset($_SESSION['login_email']);
$canRegister = !$maint && (setting('allow_signup', '1') === '1' || !empty($_SESSION['invite_token']));
if ($maint && empty($_SESSION['flash'])) flash('info', (string)setting('maintenance_message', '') ?: t('المنصة في وضع الصيانة دلوقتي. جرب بعد شوية.'));
auth_page(t('سجّل دخولك'), function () use ($email, $canRegister) {
    ?>
    <form method="post">
      <?= csrf_field() ?>
      <?= auth_input('email', t('الإيميل'), 'email', $email, true) ?>
      <?= auth_input('password', t('كلمة السر'), 'password', '', true) ?>
      <p class="auth-aux"><a href="<?= e(url('forgot')) ?>" class="auth-link"><?= e(t('نسيت كلمة المرور؟')) ?></a></p>
      <button type="submit" class="btn-primary"><?= e(t('سجّل دخولك')) ?></button>
    </form>
    <?php if ($canRegister): ?>
      <p class="auth-alt"><?= e(t('معندكش حساب؟')) ?> <a href="<?= e(url('register')) ?>" class="auth-link"><?= e(t('اعمل حساب')) ?></a></p>
    <?php endif;
}, ['sub' => !empty($_SESSION['invite_token']) ? t('سجّل الدخول لقبول الدعوة إلى الشركة.') : t('مرحبًا بعودتك. أدخل بياناتك للمتابعة.')]);
