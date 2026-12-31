<?php
if (current_user()) {
    after_login_redirect();
}

$invRow = null;
if (!empty($_SESSION['invite_token'])) {
    // دعوة شركة محذوفة أو موقوفة لا تفتح التسجيل المغلق
    $ist = db()->prepare("SELECT i.email, w.name AS ws_name FROM workspace_invites i JOIN workspaces w ON w.id = i.workspace_id AND COALESCE(w.status, 'active') = 'active' WHERE i.token = ? AND i.expires_at > NOW() AND (i.email <> '' OR i.max_uses IS NULL OR i.uses < i.max_uses)");
    $ist->execute([(string)$_SESSION['invite_token']]); $invRow = $ist->fetch() ?: null;
    if (!$invRow) unset($_SESSION['invite_token']);
}
$maint = setting('maintenance', '0') === '1'; $openSignup = setting('allow_signup', '1') === '1';
$open = ($openSignup || $invRow) && !$maint;
$old = (array)($_SESSION['reg_old'] ?? []) + ['name' => '', 'email' => strtolower(trim((string)($invRow['email'] ?? '')))]; unset($_SESSION['reg_old']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$open) redirect(url('register'));
    $pdo = db();
    $old = ['name' => trim(preg_replace('/[\p{C}<>\s]+/u', ' ', in_str($_POST, 'name', 120))), 'email' => strtolower(in_str($_POST, 'email', 200))];
    $_SESSION['reg_old'] = $old;
    $inviteMail = strtolower(trim((string)($invRow['email'] ?? '')));
    $pass = in_pass('password');
    $errors = [];
    if (too_many_attempts($pdo) || throttle_count('reg', client_ip(), 60) >= 10) $errors[] = t('محاولات كتير. استنى 15 دقيقة.');
    else {
        if ($inviteMail !== '' && $inviteMail !== $old['email']) $errors[] = t('هذه الدعوة مخصصة لبريد إلكتروني آخر. سجّل بنفس البريد الذي وصلته الدعوة.');
        if ($old['name'] === '') $errors[] = t('اكتب اسمك.'); elseif (mb_strlen($old['name']) < 2 || !preg_match('/\p{L}/u', $old['name'])) $errors[] = t('اكتب اسمك الحقيقي: حرفان على الأقل.');
        if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || strlen($old['email']) > 190) $errors[] = t('الإيميل مش صحيح.');
        if ($pass !== in_pass('password2')) $errors[] = t('كلمتين السر مش متطابقين.');
        elseif ($old['email'] !== '' && strcasecmp($pass, $old['email']) === 0) $errors[] = t('لا تستخدم بريدك الإلكتروني ككلمة مرور.');
        elseif (!$errors && ($pe = password_rule_error($pass))) $errors[] = $pe; // الفحص الخارجي بعد صحة بقية البيانات فقط
        elseif ($errors && mb_strlen($pass) < 8) $errors[] = t('كلمة السر لازم تكون 8 حروف على الأقل.');
    }
    if (!$errors) {
        // رسالة لا تجزم بوجود حساب بهذا البريد، وكل محاولة على بريد مسجّل تُحسب على العنوان
        $taken = t('تعذّر إنشاء حساب بهذا البريد. إن كان لديك حساب فسجّل الدخول، أو استعد كلمة المرور.');
        $st = $pdo->prepare("SELECT 1 FROM users WHERE email = ?");
        $st->execute([$old['email']]); $exists = (bool)$st->fetchColumn();
        $hash = password_hash($pass, PASSWORD_DEFAULT); // قبل الفرع: زمن الرد واحد في الحالتين
        $uid = 0;
        if (!$exists) {
            try {
                $pdo->prepare("INSERT INTO users (name, email, password_hash, role, last_login_at) VALUES (?, ?, ?, 'user', NOW())")->execute([$old['name'], $old['email'], $hash]);
                $uid = (int)$pdo->lastInsertId();
            } catch (PDOException $e) { if ((string)$e->getCode() !== '23000') { error_log('register: ' . $e->getMessage()); $taken = t('تعذّر إنشاء الحساب. حاول مرة أخرى.'); } } // ضغطتان في اللحظة نفسها
        }
        if ($uid) {
            throttle_hit('reg', client_ip());
            // لا تُسلَّم الدعوات هنا: البريد لم يُثبت بعد. رابط الدعوة المرسل إلى البريد هو الإثبات، وتبقى الدعوة حتى يفتحه
            unset($_SESSION['reg_old']); session_login($uid); device_remember($old['email']); sess_open($uid);
            try { $pdo->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, 'register')")->execute([$uid]); } catch (Throwable $e) {} // current_user() متخزن null من أول الصفحة
            if (empty($_SESSION['invite_token']) && !preg_match('/^index\.php\?p=tender&id=\d+$/', (string)($_SESSION['after_login'] ?? ''))) redirect(url('workspaces')); // من سجّل من صفحة منافسة يعود إلى تفاصيلها
            after_login_redirect();
        }
        record_failed_attempt($pdo);
        $errors[] = $taken;
    }
    foreach ($errors as $m) flash('error', $m);
    redirect(url('register'));
}

auth_page(t('حساب جديد'), function () use ($open, $old, $maint, $invRow) { $im = trim((string)($invRow['email'] ?? ''));
    if (!$open): ?>
      <div class="auth-alert auth-alert--warn" role="status"><?= ui_icon('lock', 'auth-alert-i') ?><p><?= e($maint ? ((string)setting('maintenance_message', '') ?: t('المنصة في وضع الصيانة دلوقتي. جرب بعد شوية.')) : t('التسجيل مقفول. اطلب لينك دعوة من صاحب الشركة.')) ?></p></div>
      <a href="<?= e(url('login')) ?>" class="btn-ghost"><?= e(t('رجوع للدخول')) ?></a>
    <?php return; endif; ?>
    <form method="post">
      <?= csrf_field() ?><?php if ($invRow): ?><input type="hidden" name="it" value="<?= e((string)$_SESSION['invite_token']) ?>"><?php endif; ?>
      <?= auth_input('name', t('اسمك'), 'text', $old['name']) ?>
      <?= auth_input('email', t('الإيميل'), 'email', $old['email'], true, $im !== '' ? ['hint' => t('الدعوة مرسلة إلى %s، ولا تنضم بها ببريد آخر.', $im)] : []) ?>
      <?= auth_input('password', t('كلمة السر'), 'password', '', true, ['new' => true]) ?>
      <?= auth_input('password2', t('اكتب كلمة السر تاني'), 'password', '', true, ['match' => 'password']) ?>
      <button type="submit" class="btn-primary"><?= e(t('إنشاء الحساب')) ?></button>
    </form>
    <p class="auth-alt"><?= e(t('عندك حساب؟')) ?> <a href="<?= e(url('login')) ?>" class="auth-link"><?= e(t('سجل دخول')) ?></a></p>
    <?php
}, ['sub' => !$open ? '' : ($invRow ? t('أنشئ حسابك للانضمام إلى شركة %s.', (string)$invRow['ws_name']) : t('أنشئ حسابك، ثم اطلب إنشاء شركتك أو انضم إلى شركة دُعيت إليها.')), 'tall' => $open]);
