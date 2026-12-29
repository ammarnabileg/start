<?php
/* تأكيد تغيير بريد الدخول من رابط وصل إلى البريد القديم أو الجديد. التأكيد بضغطة لا بفتح الرابط: برامج البريد تفتح الروابط وحدها */
header('Referrer-Policy: no-referrer');
if (isset($_GET['t'])) { $_SESSION['ec_t'] = preg_replace('/[^a-f0-9]/', '', in_str($_GET, 't', 80)); redirect(url('email_change')); }
$row = ec_find((string)($_SESSION['ec_t'] ?? ''));
$end = function (string $type, string $msg) { unset($_SESSION['ec_t']); flash($type, $msg); redirect(url(current_user() ? 'account' : 'login')); };

if ($row && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['action'] ?? '') === 'no') {
        ec_cancel((int)$row['user_id']); db()->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, 'security.email_refused')")->execute([(int)$row['user_id']]);
        $end('success', $row['side'] === 'old' ? t('أُلغي الطلب، وبقي بريدك كما هو. غيّر كلمة مرورك الآن، فمن طلب التغيير يعرفها.') : t('أُلغي الطلب.'));
    }
    try { $x = ec_confirm($row); } catch (Throwable $e) { flash('error', t('تعذر الحفظ، ولم يتغير شيء. حاول مرة أخرى.')); redirect(url('email_change')); }
    if ($x === 'done') { if (!current_user()) $_SESSION['login_email'] = (string)$row['new_email']; $end('success', t('تغيّر بريد الدخول إلى %s.', (string)$row['new_email'])); }
    if ($x === 'taken') $end('error', t('صار هذا البريد مستخدمًا في حساب آخر، فأُلغي الطلب.'));
    if ($x === 'wait') $end('success', $row['side'] === 'old' ? t('تم التأكيد من بريدك الحالي. بقي أن تفتح الرابط الذي وصل إلى البريد الجديد.') : t('تم التأكيد من البريد الجديد. بقي أن تفتح الرابط الذي وصل إلى بريدك الحالي.'));
    $end('error', t('هذا الرابط غير صالح أو انتهت صلاحيته أو استُخدم من قبل.'));
}
if (!$row) unset($_SESSION['ec_t']);

auth_page(t('تغيير بريد الدخول'), function () use ($row) {
    if (!$row): ?>
      <div class="auth-alert auth-alert--warn" role="alert"><?= ui_icon('alert', 'auth-alert-i') ?><p><?= e(t('هذا الرابط غير صالح أو انتهت صلاحيته أو استُخدم من قبل.')) ?></p></div>
      <a href="<?= e(url(current_user() ? 'account' : 'login')) ?>" class="btn-primary"><?= e(current_user() ? t('فتح حسابي') : t('تسجيل الدخول')) ?></a>
    <?php else: ?>
      <p><?= e(t('من:')) ?> <bdi dir="ltr"><?= e((string)$row['email']) ?></bdi><br><?= e(t('إلى:')) ?> <b><bdi dir="ltr"><?= e((string)$row['new_email']) ?></bdi></b></p>
      <form method="post"><?= csrf_field() ?>
        <p class="auth-hint"><?= e(t('لا يتغير البريد إلا بعد التأكيد من البريدين معًا.')) ?></p>
        <button class="btn-primary" name="action" value="yes"><?= e($row['side'] === 'old' ? t('أوافق على التغيير') : t('تأكيد هذا البريد')) ?></button>
        <button class="btn-ghost" name="action" value="no"><?= e(t('لم أطلب هذا')) ?></button>
      </form>
    <?php endif;
});
