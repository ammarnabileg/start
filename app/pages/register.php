<?php
if (current_user()) {
    after_login_redirect();
}

$invRow = null;
if (!empty($_SESSION['invite_token'])) { $ist = db()->prepare('SELECT email FROM workspace_invites WHERE token = ? AND expires_at > NOW()'); $ist->execute([(string)$_SESSION['invite_token']]); $invRow = $ist->fetch() ?: null; if (!$invRow) unset($_SESSION['invite_token']); }
$open = (setting('allow_signup', '1') === '1' || $invRow) && setting('maintenance', '0') !== '1';
$old = ['name' => '', 'email' => ''];

if ($open && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo = db();
    $old['name'] = trim((string)($_POST['name'] ?? ''));
    $old['email'] = strtolower(trim((string)($_POST['email'] ?? '')));
    if (setting('allow_signup', '1') !== '1' && $invRow && trim((string)($invRow['email'] ?? '')) !== '' && strtolower(trim((string)$invRow['email'])) !== $old['email']) { flash('error', t('هذه الدعوة مخصصة لبريد إلكتروني آخر. سجّل بنفس البريد الذي وصلته الدعوة.')); redirect(url('register')); }
    $pass = (string)($_POST['password'] ?? '');
    $errors = [];
    if (too_many_attempts($pdo)) $errors[] = t('محاولات كتير. استنى 15 دقيقة.');
    if ($old['name'] === '') $errors[] = t('اكتب اسمك.');
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) $errors[] = t('الإيميل مش صحيح.');
    if (mb_strlen($pass) < 8) $errors[] = t('كلمة السر لازم تكون 8 حروف على الأقل.');
    elseif ($pwe = pwned_password_error($pass)) $errors[] = $pwe;
    if ($pass !== (string)($_POST['password2'] ?? '')) $errors[] = t('كلمتين السر مش متطابقين.');
    if (!$errors) {
        $st = $pdo->prepare("SELECT 1 FROM users WHERE email = ?");
        $st->execute([$old['email']]);
        if ($st->fetchColumn()) {
            // منحاولش نقول "الإيميل موجود" بشكل يسهّل التخمين، بس لازم نوجهه للدخول
            record_failed_attempt($pdo);
            $errors[] = t('فيه حساب بالإيميل ده. سجل دخول بدل ما تعمل حساب جديد.');
        }
    }
    if (!$errors) {
        $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'user')")
            ->execute([mb_substr($old['name'], 0, 120), $old['email'], password_hash($pass, PASSWORD_DEFAULT)]);
        $uid = (int)$pdo->lastInsertId();
        // لا تُسلَّم الدعوات هنا: البريد لم يُثبت بعد. رابط الدعوة المرسل إلى البريد هو الإثبات، وتبقى الدعوة حتى يفتحه
        session_regenerate_id(true);
        $_SESSION['uid'] = $uid;
        try { $pdo->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, 'register')")->execute([$uid]); } catch (Throwable $e) {} // current_user() متخزن null من أول الصفحة
        if (empty($_SESSION['invite_token'])) {
            redirect(url('workspaces'));
        }
        after_login_redirect();
    }
    foreach ($errors as $m) flash('error', $m);
}

auth_page(t('حساب جديد'), function () use ($open, $old) {
    if (!$open): ?>
      <div class="auth-alert auth-alert--warn" role="status"><?= ui_icon('lock', 'auth-alert-i') ?><p><?= e(setting('maintenance', '0') === '1' ? t('المنصة في وضع الصيانة دلوقتي. جرب بعد شوية.') : t('التسجيل مقفول. اطلب لينك دعوة من صاحب الشركة.')) ?></p></div>
      <a href="<?= e(url('login')) ?>" class="btn-ghost"><?= e(t('رجوع للدخول')) ?></a>
    <?php return; endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <?= auth_input('name', t('اسمك'), 'text', $old['name']) ?>
      <?= auth_input('email', t('الإيميل'), 'email', $old['email'], true) ?>
      <?= auth_input('password', t('كلمة السر'), 'password', '', true, ['new' => true]) ?>
      <?= auth_input('password2', t('اكتب كلمة السر تاني'), 'password', '', true, ['match' => 'password']) ?>
      <button type="submit" class="btn-primary"><?= e(t('إنشاء الحساب')) ?></button>
    </form>
    <p class="auth-alt"><?= e(t('عندك حساب؟')) ?> <a href="<?= e(url('login')) ?>" class="auth-link"><?= e(t('سجل دخول')) ?></a></p>
    <?php
}, ['sub' => $open ? t('أنشئ حسابك، ثم اطلب إنشاء شركتك أو انضم إلى شركة دُعيت إليها.') : '', 'tall' => $open]);
