<?php
/* اختيار كلمة سر جديدة من رابط الإيميل. يعمل أيضًا لمن دخل بالفعل على الجهاز نفسه */
header('Referrer-Policy: no-referrer');
$pdo = db();
// الرمز ينتقل إلى الجلسة ويختفي من شريط العنوان وسجل المتصفح
if (isset($_GET['t'])) { $_SESSION['reset_t'] = preg_replace('/[^a-f0-9]/', '', in_str($_GET, 't', 80)); redirect(url('reset')); }
$tok = (string)($_SESSION['reset_t'] ?? '');
$find = function (bool $lock) use ($pdo, $tok): ?array {
    if (strlen($tok) !== 64) return null;
    $st = $pdo->prepare("SELECT r.id, r.user_id, u.email, u.name FROM password_resets r JOIN users u ON u.id = r.user_id WHERE r.token_hash = ? AND r.used_at IS NULL AND r.expires_at > NOW() AND COALESCE(u.status, 'active') = 'active'" . ($lock ? ' FOR UPDATE' : ''));
    $st->execute([hash('sha256', $tok)]);
    return $st->fetch() ?: null;
};
$row = $find(false);

if ($row && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $p1 = in_pass('password');
    if ($p1 !== in_pass('password2')) flash('error', t('كلمتا السر غير متطابقتين.'));
    elseif ($pe = password_rule_error($p1)) flash('error', $pe);
    else {
        $hash = password_hash($p1, PASSWORD_DEFAULT); $done = false;
        // معًا أو لا شيء: لا يُستهلك الرابط دون تغيير كلمة المرور، ولا يُستخدم مرتين
        $pdo->beginTransaction();
        try {
            if ($row = $find(true)) {
                $uid = (int)$row['user_id'];
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $uid]);
                $pdo->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$uid]);
                $pdo->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, 'auth.password_reset')")->execute([$uid]);
                $done = true;
                sess_end($uid);
            }
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log('reset: ' . $e->getMessage()); flash('error', t('تعذّر حفظ كلمة المرور. الرابط ما زال صالحًا، حاول مرة أخرى.')); }
        if ($done) {
            throttle_clear('acc', strtolower((string)$row['email']));
            // تنبيه صاحب الحساب: إن لم يكن هو من غيّرها فسيعرف فورًا
            mail_after_response([(string)$row['email']], t('تم تغيير كلمة مرور حسابك'), '<div style="font-family:Tahoma,Arial,sans-serif;font-size:15px;line-height:1.8;color:#081510" dir="' . (is_rtl() ? 'rtl' : 'ltr') . '"><p>' . e(t('مرحبًا %s،', (string)$row['name'])) . '</p><p>' . e(t('تم تغيير كلمة مرور حسابك، وخرج حسابك من كل الأجهزة. إن لم تكن أنت من فعل ذلك فاطلب رابط استعادة جديدًا فورًا.')) . '</p></div>');
            session_regenerate_id(true); $_SESSION = array_intersect_key($_SESSION, array_flip(['invite_token', 'after_login'])); $_SESSION['login_email'] = (string)$row['email'];
            flash('success', t('تم تغيير كلمة السر. سجّل دخولك بالكلمة الجديدة.'));
            redirect(url('login'));
        }
    }
    redirect(url('reset'));
}
if (!$row) unset($_SESSION['reset_t']);

auth_page(t('كلمة سر جديدة'), function () use ($row) {
    if (!$row): ?>
      <div class="auth-alert auth-alert--warn" role="alert"><?= ui_icon('alert', 'auth-alert-i') ?><p><?= e(t('هذا الرابط غير صالح أو انتهت صلاحيته أو استُخدم من قبل. اطلب رابطًا جديدًا.')) ?></p></div>
      <a href="<?= e(url(current_user() ? 'account' : 'forgot')) ?>" class="btn-primary"><?= e(current_user() ? t('فتح إعدادات الحساب') : t('اطلب رابطًا جديدًا')) ?></a>
    <?php else: ?>
      <form method="post">
        <?= csrf_field() ?>
        <input type="email" name="u" value="<?= e((string)$row['email']) ?>" autocomplete="username" readonly hidden>
        <?= auth_input('password', t('كلمة السر الجديدة'), 'password', '', true, ['new' => true]) ?>
        <?= auth_input('password2', t('اكتب كلمة السر تاني'), 'password', '', true, ['match' => 'password']) ?>
        <p class="auth-hint"><?= e(t('بعد الحفظ يخرج حسابك من كل الأجهزة، ثم تدخل بالكلمة الجديدة.')) ?></p>
        <button type="submit" class="btn-primary"><?= e(t('حفظ كلمة المرور')) ?></button>
      </form>
    <?php endif;
}, ['sub' => $row ? t('اختر كلمة مرور جديدة لحساب %s.', preg_replace('/^(.{1,2})[^@]*/u', '$1***', (string)$row['email'])) : '']);
