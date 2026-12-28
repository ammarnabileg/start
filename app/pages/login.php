<?php
if (current_user()) {
    after_login_redirect();
}

$maint = setting('maintenance', '0') === '1';

// الخطوة الثانية: كلمة المرور صحيحة وننتظر الرمز. لا uid في الجلسة حتى الآن، فكل الصفحات الأخرى مغلقة
if (!empty($_SESSION['tfa'])) {
    $w = (array)$_SESSION['tfa']; $st = db()->prepare('SELECT id, email, password_hash, role, status FROM users WHERE id = ?'); $st->execute([(int)$w['uid']]); $tu = $st->fetch() ?: null;
    $gone = !$tu || time() - (int)$w['at'] > TFA_WAIT || !hash_equals((string)$w['fp'], hash('sha256', (string)$tu['password_hash'])) || ($tu['status'] ?? 'active') !== 'active' || ($maint && $tu['role'] !== 'admin');
    $act = $_SERVER['REQUEST_METHOD'] === 'POST' ? in_str($_POST, 'step', 10) : '';
    if ($gone || $act === 'back' || ($act === '' && $_SERVER['REQUEST_METHOD'] === 'POST')) {
        unset($_SESSION['tfa']); if ($tu) $_SESSION['login_email'] = (string)$tu['email'];
        if ($gone) flash('info', t('انتهت مهلة كتابة الرمز. سجّل دخولك مرة أخرى.'));
        redirect(url('login'));
    }
    if ($act === 'code') {
        $er = null; $how = tfa_verify((int)$tu['id'], strtolower((string)$tu['email']), in_str($_POST, 'code', 40), $er);
        if ($how === null) { flash('error', (string)$er); redirect(url('login')); }
        unset($_SESSION['tfa']); login_finish((int)$tu['id'], strtolower((string)$tu['email']));
        if ($how === 'code') { // رمز احتياطي استُهلك: تذكير بالباقي
            $left = count((array)json_decode((string)(tfa_row((int)$tu['id'])['codes'] ?? '[]'), true));
            db()->prepare("INSERT INTO activity_log (user_id, action, details) VALUES (?, 'account.tfa_code', ?)")->execute([(int)$tu['id'], (string)$left]);
            flash('info', t('دخلت برمز احتياطي، والباقي %s. يمكنك إنشاء رموز جديدة من صفحة حسابي.', $left));
        }
        after_login_redirect();
    }
    auth_page(t('التحقق بخطوتين'), function () {
        ?>
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="step" value="code">
          <?= auth_input('code', t('رمز التحقق'), 'text', '', true, ['autocomplete' => 'one-time-code']) ?>
          <p class="auth-alt"><?= e(t('فقدت هاتفك؟ اكتب هنا أحد رموزك الاحتياطية.')) ?></p>
          <button type="submit" class="btn-primary"><?= e(t('تأكيد')) ?></button>
        </form>
        <form method="post" class="auth-alt"><?= csrf_field() ?><input type="hidden" name="step" value="back"><button class="auth-link"><?= e(t('العودة إلى تسجيل الدخول')) ?></button></form>
        <?php
    }, ['sub' => t('افتح تطبيق المصادقة في هاتفك واكتب الرمز المكوّن من 6 أرقام.')]);
}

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
            clear_attempts($pdo);
            if (password_needs_rehash((string)$u['password_hash'], PASSWORD_DEFAULT)) {
                $nh = password_hash($pass, PASSWORD_DEFAULT);
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ? AND password_hash = ?')->execute([$nh, $u['id'], $u['password_hash']]); $u['password_hash'] = $nh;
            }
            if (tfa_on((int)$u['id'])) { // كلمة المرور صحيحة، ولا دخول قبل رمز الخطوة الثانية
                session_regenerate_id(true); $_SESSION['tfa'] = ['uid' => (int)$u['id'], 'at' => time(), 'fp' => hash('sha256', (string)$u['password_hash'])];
                redirect(url('login'));
            }
            login_finish((int)$u['id'], $email);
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
