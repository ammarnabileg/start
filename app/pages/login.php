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

// رابط الدخول بالبريد: الرمز ينتقل إلى الجلسة، ولا يُستهلك إلا بضغطة زر، لأن بعض خوادم البريد تفتح الروابط لفحصها
if (isset($_GET['lt'])) { header('Referrer-Policy: no-referrer'); $_SESSION['ll'] = preg_replace('/[^a-f0-9]/', '', in_str($_GET, 'lt', 80)); redirect(url('login', ['link' => 'open'])); }
$ll = ll_on() ? in_str($_GET, 'link', 5) : '';
if ($ll === 'open') {
    $lu = ll_user((string)($_SESSION['ll'] ?? '')); if ($lu && $maint && $lu['role'] !== 'admin') $lu = null;
    if ($lu && $_SERVER['REQUEST_METHOD'] === 'POST') {
        unset($_SESSION['ll']);
        if (!ll_use($lu)) { flash('error', t('استُخدم هذا الرابط من قبل. اطلب رابطًا جديدًا.')); redirect(url('login', ['link' => 'ask'])); }
        if (tfa_both((int)$lu['id'])) { session_regenerate_id(true); $_SESSION['tfa'] = ['uid' => (int)$lu['id'], 'at' => time(), 'fp' => hash('sha256', (string)$lu['password_hash'])]; redirect(url('login')); }
        login_finish((int)$lu['id'], strtolower((string)$lu['email'])); after_login_redirect();
    }
    if (!$lu) unset($_SESSION['ll']);
    auth_page($lu ? t('الدخول إلى حسابك') : t('الرابط غير صالح'), function () use ($lu) {
        if ($lu): ?><form method="post"><?= csrf_field() ?><p class="auth-alt"><bdi dir="ltr"><?= e((string)$lu['email']) ?></bdi></p><button type="submit" class="btn-primary"><?= e(t('سجّل دخولك')) ?></button></form>
        <?php else: ?><a href="<?= e(url('login', ['link' => 'ask'])) ?>" class="btn-primary"><?= e(t('اطلب رابطًا جديدًا')) ?></a><?php endif; ?>
        <p class="auth-alt"><a href="<?= e(url('login')) ?>" class="auth-link"><?= e(t('الدخول بكلمة المرور')) ?></a></p><?php
    }, ['sub' => $lu ? t('اضغط الزر لإكمال الدخول.') : t('انتهت صلاحية الرابط أو استُخدم من قبل أو تغيّرت كلمة المرور بعد إرساله.')]);
}
if ($ll === 'ask') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $email = strtolower(in_str($_POST, 'email', 200));
        if (throttle_count('ll', client_ip(), 60) >= 5) flash('error', t('طلبات كثيرة. انتظر ساعة ثم حاول مرة أخرى.'));
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) flash('error', t('اكتب بريدًا إلكترونيًا صحيحًا.'));
        else { // الرد وزمنه واحد سواء كان البريد مسجّلًا أو لا
            throttle_hit('ll', client_ip()); $many = throttle_count('llm', $email, 60) >= 3; throttle_hit('llm', $email);
            $st = db()->prepare("SELECT id, email, password_hash, role, status FROM users WHERE email = ?"); $st->execute([$email]); $lu = $st->fetch() ?: null;
            register_shutdown_function(function () use ($lu, $many, $maint) {
                response_finish(); if (!$lu || $many || ($lu['status'] ?? 'active') !== 'active' || ($maint && $lu['role'] !== 'admin')) return;
                try { ll_send($lu); } catch (Throwable $e) { error_log('login link: ' . $e->getMessage()); }
            });
            $_SESSION['ll_sent'] = 1;
        }
        redirect(url('login', ['link' => 'ask']));
    }
    $sent = !empty($_SESSION['ll_sent']); unset($_SESSION['ll_sent']);
    auth_page($sent ? t('تحقّق من بريدك الإلكتروني') : t('الدخول برابط من بريدك'), function () use ($sent) {
        if ($sent): ?><div class="auth-alert auth-alert--success" role="status"><?= ui_icon('mail', 'auth-alert-i') ?><p><?= e(t('إن كان هذا البريد مسجّلًا لدينا، فستصلك خلال دقائق رسالة فيها رابط صالح %s دقيقة. راجع مجلد الرسائل غير المرغوبة أيضًا.', LL_MIN)) ?></p></div>
        <?php else: ?><form method="post"><?= csrf_field() ?><?= auth_input('email', t('الإيميل'), 'email', '', true) ?><button type="submit" class="btn-primary"><?= e(t('أرسل رابط الدخول')) ?></button></form><?php endif; ?>
        <p class="auth-alt"><a href="<?= e(url('login')) ?>" class="auth-link"><?= e(t('الدخول بكلمة المرور')) ?></a></p><?php
    }, ['sub' => $sent ? '' : t('نرسل إليك رابطًا تدخل به دون كتابة كلمة المرور. إن كان التحقق بخطوتين مفعّلًا فسنطلب الرمز أيضًا.')]);
}

// الدخول برمز تطبيق المصادقة بدل كلمة المرور، لمن ربط التطبيق بحسابه
$appOn = !(defined('DEMO_MODE') && DEMO_MODE);
if ($appOn && in_str($_GET, 'via', 5) === 'app') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $email = strtolower(in_str($_POST, 'email', 190)); $er = null; $au = tfa_direct($email, in_str($_POST, 'code', 40), $maint, $er);
        if (!$au) { $_SESSION['login_email'] = $email; flash('error', (string)$er); redirect(url('login', ['via' => 'app'])); }
        login_finish((int)$au['id'], strtolower((string)$au['email'])); $_SESSION['app_in'] = ['uid' => (int)$au['id'], 'at' => time()];
        db()->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, 'security.app_login')")->execute([(int)$au['id']]);
        sec_mail($au, t('دخول إلى حسابك برمز التطبيق'), t('سُجّل دخول إلى حسابك برمز تطبيق المصادقة دون كلمة مرور. إن لم تكن أنت فغيّر كلمة مرورك وأوقف هذه الطريقة من صفحة «حسابي» فورًا.'));
        flash('info', t('دخلت برمز التطبيق. لاختيار كلمة مرور جديدة افتح «حسابي» خلال %s دقيقة، ولن نطلب الكلمة القديمة.', APP_IN_MIN));
        after_login_redirect();
    }
    $email = (string)($_SESSION['login_email'] ?? $_SESSION['forgot_email'] ?? ''); unset($_SESSION['login_email']);
    auth_page(t('الدخول برمز التطبيق'), function () use ($email) { ?>
        <form method="post">
          <?= csrf_field() ?>
          <?= auth_input('email', t('الإيميل'), 'email', $email, true) ?>
          <?= auth_input('code', t('الرمز من التطبيق (6 أرقام)'), 'text', '', true, ['autocomplete' => 'one-time-code']) ?>
          <button type="submit" class="btn-primary"><?= e(t('سجّل دخولك')) ?></button>
        </form>
        <p class="auth-alt"><?= e(t('لم تفعّل هذه الطريقة من قبل؟')) ?> <a href="<?= e(url('forgot')) ?>" class="auth-link"><?= e(t('استعد كلمة المرور')) ?></a></p>
        <p class="auth-alt"><a href="<?= e(url('login')) ?>" class="auth-link"><?= e(t('الدخول بكلمة المرور')) ?></a></p>
    <?php }, ['sub' => t('افتح Microsoft Authenticator في هاتفك واكتب الرمز الظاهر لحسابك هنا، دون كلمة مرور.')]);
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
        // لوحة مفاتيح الهاتف قد تضيف مسافة في الطرف أو تكتب الأرقام عربية: تُجرَّب الكلمة مصحّحة مرة واحدة
        $good = password_check($u, $pass); $fix = trim(strtr($pass, array_combine(preg_split('//u', '٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY), array_map('strval', array_merge(range(0, 9), range(0, 9))))));
        if (!$good && $fix !== $pass && $fix !== '' && password_check($u, $fix)) { $good = true; $pass = $fix; }
        if (!$good) {
            record_failed_attempt($pdo); throttle_hit('acc', $email);
            flash('error', t('البريد أو كلمة المرور غير صحيحة. اضغط رمز العين لتتأكد مما كتبته، أو استعد كلمة المرور.'));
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
            if (tfa_both((int)$u['id'])) { // طلب صاحب الحساب الاثنين معًا: كلمة المرور صحيحة، ولا دخول قبل رمز الخطوة الثانية
                session_regenerate_id(true); $_SESSION['tfa'] = ['uid' => (int)$u['id'], 'at' => time(), 'fp' => hash('sha256', (string)$u['password_hash'])];
                redirect(url('login'));
            }
            login_finish((int)$u['id'], $email);
            after_login_redirect();
        }
    }
    redirect(url('login')); // تحديث الصفحة بعد الخطأ لا يعيد إرسال كلمة المرور ولا يُحسب محاولة جديدة
}

$email = (string)($_SESSION['login_email'] ?? ''); unset($_SESSION['login_email']); if ($email !== '') $_SESSION['forgot_email'] = $email; // «نسيت كلمة المرور؟» تبدأ بالبريد نفسه
if ($email === '' && !empty($_SESSION['invite_token'])) { $st = db()->prepare('SELECT email FROM workspace_invites WHERE token = ? AND expires_at > NOW()'); $st->execute([(string)$_SESSION['invite_token']]); $email = (string)$st->fetchColumn(); }
$canRegister = !$maint && (setting('allow_signup', '1') === '1' || !empty($_SESSION['invite_token']));
if ($maint && empty($_SESSION['flash'])) flash('info', (string)setting('maintenance_message', '') ?: t('المنصة في وضع الصيانة دلوقتي. جرب بعد شوية.'));
auth_page(t('سجّل دخولك'), function () use ($email, $canRegister, $appOn) {
    ?>
    <form method="post">
      <?= csrf_field() ?>
      <?= auth_input('email', t('الإيميل'), 'email', $email, true) ?>
      <?= auth_input('password', t('كلمة السر'), 'password', '', true) ?>
      <p class="auth-aux"><a href="<?= e(url('forgot')) ?>" class="auth-link"><?= e(t('نسيت كلمة المرور؟')) ?></a><?php if (wa_agent_ready()): ?><a href="<?= e(url('forgot', ['via' => 'wa'])) ?>" class="auth-link"><?= e(t('استعادة عبر واتساب')) ?></a><?php endif; ?></p>
      <button type="submit" class="btn-primary"><?= e(t('سجّل دخولك')) ?></button>
      <?php if ($appOn): ?><a href="<?= e(url('login', ['via' => 'app'])) ?>" class="btn-ghost"><?= ui_icon('lock', 'w-4 h-4') ?><?= e(t('الدخول برمز Microsoft Authenticator')) ?></a><?php endif; ?>
    </form>
    <?php if (ll_on()): ?><p class="auth-alt"><a href="<?= e(url('login', ['link' => 'ask'])) ?>" class="auth-link"><?= e(t('الدخول برابط من بريدك')) ?></a></p><?php endif; ?>
    <?php if ($canRegister): ?>
      <p class="auth-alt"><?= e(t('معندكش حساب؟')) ?> <a href="<?= e(url('register')) ?>" class="auth-link"><?= e(t('اعمل حساب')) ?></a></p>
    <?php endif;
}, ['sub' => !empty($_SESSION['invite_token']) ? t('سجّل الدخول لقبول الدعوة إلى الشركة.') : t('مرحبًا بعودتك. أدخل بياناتك للمتابعة.')]);
