<?php
if (current_user()) {
    after_login_redirect();
}

$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo = db();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $pass = (string)($_POST['password'] ?? '');
    if (too_many_attempts($pdo)) {
        flash('error', t('محاولات كتير غلط. استنى 15 دقيقة وجرب تاني.'));
    } else {
        $st = $pdo->prepare("SELECT * FROM users WHERE email = ?");
        $st->execute([$email]);
        $u = $st->fetch();
        if (!$u) password_verify($pass, '$2y$10$vThJ135o1j48bzQZI4e04OtHwuSVVXz70x7hTQN9/AGXQFUTYHz16'); // توقيت ثابت
        if ($u && password_verify($pass, $u['password_hash']) && ($u['status'] ?? 'active') !== 'active') {
            flash('error', t('الحساب ده موقوف. كلم مدير النظام.'));
        } elseif ($u && password_verify($pass, $u['password_hash']) && setting('maintenance', '0') === '1' && $u['role'] !== 'admin') {
            flash('error', (string)setting('maintenance_message', '') ?: t('المنصة في وضع الصيانة دلوقتي. جرب بعد شوية.'));
        } elseif ($u && password_verify($pass, $u['password_hash'])) {
            clear_attempts($pdo);
            $pdo->prepare("UPDATE users SET last_login_at = NOW() WHERE id = ?")->execute([$u['id']]);
            session_regenerate_id(true); unset($_SESSION['csrf']); // توكن جديد بعد الدخول
            unset($_SESSION['impersonator'], $_SESSION['imp_pwfp'], $_SESSION['pwfp'], $_SESSION['ws']);
            $_SESSION['uid'] = (int)$u['id'];
            // مباشرة بالـ id، لأن current_user() متخزن قبل الدخول
            $pdo->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, 'login')")->execute([$u['id']]);
            after_login_redirect();
        }
        else {
            record_failed_attempt($pdo);
            flash('error', t('الإيميل أو كلمة السر غلط.'));
        }
    }
}

$canRegister = setting('allow_signup', '1') === '1' || !empty($_SESSION['invite_token']);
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
}, ['sub' => t('مرحبًا بعودتك. أدخل بياناتك للمتابعة.')]);
