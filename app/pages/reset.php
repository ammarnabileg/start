<?php
/* اختيار كلمة سر جديدة من رابط الإيميل */
if (current_user()) after_login_redirect();

$pdo = db();
$tok = preg_replace('/[^a-f0-9]/', '', (string)($_GET['t'] ?? $_POST['t'] ?? ''));
$row = null;
if (strlen($tok) === 64) {
    $st = $pdo->prepare('SELECT r.id, r.user_id, u.status FROM password_resets r JOIN users u ON u.id = r.user_id WHERE r.token_hash = ? AND r.used_at IS NULL AND r.expires_at > NOW()');
    $st->execute([hash('sha256', $tok)]); $row = $st->fetch() ?: null;
    if ($row && ($row['status'] ?? 'active') !== 'active') $row = null;
}

if ($row && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $p1 = (string)($_POST['password'] ?? ''); $p2 = (string)($_POST['password2'] ?? '');
    if (mb_strlen($p1) < 8) flash('error', t('كلمة السر لازم تكون 8 حروف على الأقل.'));
    elseif ($p1 !== $p2) flash('error', t('كلمتا السر غير متطابقتين.'));
    elseif ($pwe = pwned_password_error($p1)) flash('error', $pwe);
    else {
        // الاستخدام ذرّي: الرابط بيتحرق قبل تغيير كلمة السر عشان مايتستخدمش مرتين
        $u = $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = ? AND used_at IS NULL'); $u->execute([(int)$row['id']]);
        if ($u->rowCount()) {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($p1, PASSWORD_DEFAULT), (int)$row['user_id']]);
            $pdo->prepare('DELETE FROM password_resets WHERE user_id = ? AND id <> ?')->execute([(int)$row['user_id'], (int)$row['id']]);
            $pdo->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, 'auth.password_reset')")->execute([(int)$row['user_id']]);
            flash('success', t('تم تغيير كلمة السر. سجّل دخولك بالكلمة الجديدة.'));
            redirect(url('login'));
        }
        $row = null;
    }
}

auth_page(t('كلمة سر جديدة'), function () use ($row, $tok) {
    if (!$row): ?>
      <div class="auth-alert auth-alert--warn" role="alert"><?= ui_icon('alert', 'auth-alert-i') ?><p><?= e(t('هذا الرابط غير صالح أو انتهت صلاحيته أو استُخدم من قبل. اطلب رابطًا جديدًا.')) ?></p></div>
      <a href="<?= e(url('forgot')) ?>" class="btn-primary"><?= e(t('اطلب رابطًا جديدًا')) ?></a>
    <?php else: ?>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="t" value="<?= e($tok) ?>">
        <?= auth_input('password', t('كلمة السر الجديدة'), 'password', '', true, ['new' => true]) ?>
        <?= auth_input('password2', t('اكتب كلمة السر تاني'), 'password', '', true, ['match' => 'password']) ?>
        <button type="submit" class="btn-primary"><?= e(t('حفظ كلمة المرور')) ?></button>
      </form>
    <?php endif;
}, ['sub' => $row ? t('اختر كلمة مرور جديدة لحسابك.') : '']);
