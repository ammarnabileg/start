<?php
/* نسيت كلمة السر: إيميل فيه رابط إعادة تعيين صالح ساعة واحدة ولمرة واحدة */
if (current_user()) after_login_redirect();

$sent = false; $email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo = db();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $fip = 'fp:' . substr(hash('sha256', client_ip()), 0, 40);
    $fc = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND created_at > (NOW() - INTERVAL 1 HOUR)'); $fc->execute([$fip]);
    if ((int)$fc->fetchColumn() >= 5) {
        flash('error', t('طلبات كثيرة. انتظر ساعة ثم حاول مرة أخرى.'));
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash('error', t('اكتب بريدًا إلكترونيًا صحيحًا.'));
    } else {
        $pdo->prepare('INSERT INTO login_attempts (ip) VALUES (?)')->execute([$fip]); // عداد خاص بطلبات الاسترجاع (5 في الساعة)
        $st = $pdo->prepare("SELECT id, name, email, status FROM users WHERE email = ?"); $st->execute([$email]); $u = $st->fetch();
        $recent = 0; if ($u) { $rc = $pdo->prepare('SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND created_at > (NOW() - INTERVAL 1 HOUR)'); $rc->execute([(int)$u['id']]); $recent = (int)$rc->fetchColumn(); }
        if ($u && ($u['status'] ?? 'active') === 'active' && $recent < 3 && site_base() !== '') {
            $tok = bin2hex(random_bytes(32));
            $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([(int)$u['id']]); $pdo->exec('DELETE FROM password_resets WHERE expires_at < (NOW() - INTERVAL 1 DAY)');
            $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 60 MINUTE))')->execute([(int)$u['id'], hash('sha256', $tok)]);
            $link = site_base() . '/' . url('reset', ['t' => $tok]); // العنوان الموثوق مش Host الطلب
            $html = '<div style="font-family:Tahoma,Arial,sans-serif;font-size:15px;line-height:1.8;color:#081510" dir="' . (is_rtl() ? 'rtl' : 'ltr') . '">'
                . '<p>' . e(t('مرحبًا %s،', (string)$u['name'])) . '</p>'
                . '<p>' . e(t('وصلنا طلب لإعادة تعيين كلمة السر لحسابك. اضغط الزر لاختيار كلمة سر جديدة. الرابط صالح لمدة ساعة ولمرة واحدة.')) . '</p>'
                . '<p><a href="' . e($link) . '" style="display:inline-block;background:#078A4C;color:#fff;padding:10px 20px;border-radius:10px;text-decoration:none">' . e(t('إعادة تعيين كلمة السر')) . '</a></p>'
                . '<p style="color:#5C6862;font-size:13px">' . e(t('إن لم تطلب ذلك فتجاهل هذه الرسالة، ولن يتغير شيء في حسابك.')) . '</p></div>';
            $to = (string)$u['email']; $subj = t('إعادة تعيين كلمة السر');
            // الإرسال بعد ما الرد يوصل للمتصفح: زمن الرد واحد سواء الإيميل مسجّل أو لأ
            register_shutdown_function(function () use ($to, $subj, $html) { if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request(); try { send_mail($to, $subj, $html, smtp_platform_config()); } catch (Throwable $e) { error_log('reset mail: ' . $e->getMessage()); } });
        }
        $sent = true; // نفس الرد سواء الإيميل موجود أو لأ
    }
}

auth_page($sent ? t('تحقّق من بريدك الإلكتروني') : t('نسيت كلمة المرور؟'), function () use ($sent, $email) {
    if ($sent): ?>
      <div class="auth-alert auth-alert--success" role="status"><?= ui_icon('mail', 'auth-alert-i') ?><p><?= e(t('إن كان هذا البريد مسجّلًا لدينا، فستصلك خلال دقائق رسالة فيها رابط لإعادة تعيين كلمة المرور. تفقّد أيضًا مجلد الرسائل غير المرغوبة.')) ?></p></div>
      <a href="<?= e(url('login')) ?>" class="btn-ghost"><?= e(t('العودة لتسجيل الدخول')) ?></a>
    <?php else: ?>
      <form method="post">
        <?= csrf_field() ?>
        <?= auth_input('email', t('الإيميل'), 'email', $email, true) ?>
        <button type="submit" class="btn-primary"><?= e(t('أرسل رابط إعادة التعيين')) ?></button>
      </form>
      <p class="auth-alt"><a href="<?= e(url('login')) ?>" class="auth-link"><?= e(t('العودة لتسجيل الدخول')) ?></a></p>
    <?php endif;
}, ['sub' => $sent ? '' : t('أدخل بريدك الإلكتروني وسنرسل إليك رابطًا لاختيار كلمة مرور جديدة.')]);
