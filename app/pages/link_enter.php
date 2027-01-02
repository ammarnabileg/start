<?php
/** دخول المستخدم القادم من نظام شركته. GET لا يستهلك التذكرة (معاينات الروابط)، والدخول بـ POST */
header('Referrer-Policy: no-referrer'); header('Cache-Control: no-store');
$t = in_str($_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET, 't', 80);
$tk = DEMO_MODE || !empty($_SESSION['impersonator']) ? null : xl_ticket_get($t);
$bad = function (string $m = '') { auth_page(t('الدخول من نظام شركتك'), function () use ($m) {
    echo '<div class="auth-alert auth-alert--warn" role="alert">' . ui_icon('alert', 'auth-alert-i') . '<p>' . e($m ?: t('انتهت صلاحية هذا الرابط أو استُخدم من قبل. ارجع إلى نظام شركتك وافتحه من جديد.')) . '</p></div><a href="' . e(url(current_user() ? 'dashboard' : 'login')) . '" class="btn-ghost">' . e(current_user() ? t('للصفحة الرئيسية') : t('تسجيل الدخول')) . '</a>'; }); };
if (!$tk) { $bad(); return; }
$x = $tk['x']; $l = $tk['l']; $wid = (int)$l['workspace_id']; $me = current_user(); $post = $_SERVER['REQUEST_METHOD'] === 'POST';
$st = db()->prepare('SELECT name FROM workspaces WHERE id = ?'); $st->execute([$wid]); $wn = (string)$st->fetchColumn();
$auto = $x['kind'] === 'login' && xl_can_auto($x, $wid);

if ($auto) {
    if ($post) {
        if (xl_member_role($wid, (int)$x['user_id']) === '' || !xl_ticket_use((int)$x['tid'])) { $bad(); return; }
        if ($me && !empty($_SESSION['sk'])) sess_end_token((int)$me['id'], (string)$_SESSION['sk']);
        unset($_SESSION['invite_token'], $_SESSION['after_login']);
        login_finish((int)$x['user_id'], (string)$x['email']);
        $_SESSION['ws'] = $wid; $_SESSION['xl'] = ['id' => (int)$x['id'], 'wid' => $wid];
        db()->prepare('UPDATE xl_users SET last_at = NOW() WHERE id = ?')->execute([(int)$x['id']]); xl_log((int)$l['system_id'], (int)$l['id'], (int)$x['user_id'], 'login');
        redirect(url('dashboard'));
    }
    $other = $me && (int)$me['id'] !== (int)$x['user_id'];
    auth_page(t('الدخول إلى شركتك'), function () use ($x, $l, $wn, $t, $me, $other) { ?>
      <p class="auth-lead"><?= e(t('ستدخل إلى «%s» باسم %s، من نظام %s.', $wn, $x['name'], $l['sys_name'])) ?></p>
      <?php if ($other): ?><div class="auth-alert auth-alert--warn" role="alert"><?= ui_icon('alert', 'auth-alert-i') ?><p><?= e(t('أنت داخل الآن بحساب آخر: %s. المتابعة تخرجك منه.', (string)$me['email'])) ?></p></div><?php endif; ?>
      <form method="post" action="<?= e(url('link_enter')) ?>" id="xl-go"><?= csrf_field() ?><input type="hidden" name="t" value="<?= e($t) ?>"><button class="btn-primary"><?= e(t('دخول')) ?></button></form>
      <script<?= csp_nz() ?>>try { history.replaceState(null, '', location.pathname<?= clean_on() ? '' : " + '?p=link_enter'" ?>); } catch (e) {}<?php if (!$other): ?> document.getElementById('xl-go').submit();<?php endif; ?></script>
    <?php }); return;
}

// حساب سابق (أو فعّل التحقق بخطوتين): يسجّل صاحبه الدخول بنفسه، ولا تفتحه التذكرة
$mail = ''; if ($x['user_id']) { $st = db()->prepare('SELECT email FROM users WHERE id = ?'); $st->execute([(int)$x['user_id']]); $mail = (string)$st->fetchColumn(); } else $mail = (string)$x['email'];
if (!$me) {
    $_SESSION['after_login'] = 'index.php?p=link_enter&t=' . $t;
    auth_page(t('الدخول إلى شركتك'), function () use ($wn, $mail) { ?>
      <p class="auth-lead"><?= e(t('لديك حساب سابق بهذا البريد. سجّل الدخول به مرة واحدة لتفتح «%s».', $wn)) ?></p>
      <p class="text-center text-sm text-ink-600" dir="ltr"><?= e($mail) ?></p>
      <a href="<?= e(url('login')) ?>" class="btn-primary"><?= e(t('تسجيل الدخول')) ?></a>
    <?php }); return;
}
if (strcasecmp((string)$me['email'], $mail) !== 0 || ($x['user_id'] && (int)$x['user_id'] !== (int)$me['id'])) { $bad(t('هذا الرابط يخص حسابًا آخر. اخرج من حسابك الحالي ثم افتحه من نظام شركتك.')); return; }
if (!empty($_SESSION['xl'])) { $bad(t('سجّل الدخول بكلمة مرورك أولًا، ثم افتح الرابط من نظام شركتك.')); return; } // جلسة فتحها نظام آخر لا تُثبت ملكية البريد
if (is_admin()) { $bad(t('حساب مدير المنصة لا يُربط بنظام خارجي.')); return; }
if ($x['user_id']) { // وافق من قبل
    if (xl_member_role($wid, (int)$me['id']) === '' || !xl_ticket_use((int)$x['tid'])) { $bad(); return; }
    $_SESSION['ws'] = $wid; db()->prepare('UPDATE xl_users SET last_at = NOW() WHERE id = ?')->execute([(int)$x['id']]); xl_log((int)$l['system_id'], (int)$l['id'], (int)$me['id'], 'login');
    redirect(url('dashboard'));
}
if ($post) {
    if (($_POST['answer'] ?? '') !== 'accept') { xl_ticket_use((int)$x['tid']); flash('info', t('لم يُربط حسابك.')); redirect(url('dashboard')); }
    if (!xl_ticket_use((int)$x['tid'])) { $bad(); return; }
    $pdo = db(); $uid = (int)$me['id']; $now = xl_member_role($wid, $uid); $rm = json_decode((string)setting('ws_removed_' . $wid, '[]'), true) ?: [];
    if ($now === '' && isset($rm[(string)$uid])) { $bad(t('حذفك مسؤول هذه الشركة من فريقها. اطلب منه إضافتك من جديد.')); return; }
    $role = (string)$x['role']; if ($now === '' && !valid_role($role, $wid)) { $bad(t('دور المستخدمين الجدد لم يعد موجودًا. أخبر مسؤول شركتك.')); return; }
    $pdo->beginTransaction();
    try {
        if ($now === '') $pdo->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status, invited_by) VALUES (?, ?, ?, 'active', ?) ON DUPLICATE KEY UPDATE status = 'active', role = VALUES(role)")->execute([$wid, $uid, $role, $l['requested_by'] ?: null]);
        $pdo->prepare('UPDATE xl_users SET user_id = ?, created = 0, joined = ?, last_at = NOW() WHERE id = ? AND user_id IS NULL')->execute([$uid, $now === '' ? 1 : 0, (int)$x['id']]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log('link_enter: ' . $e->getMessage()); $bad(t('تعذّر الربط. افتح الرابط من نظام شركتك من جديد.')); return; }
    $_SESSION['ws'] = $wid; user_workspaces(true); xl_log((int)$l['system_id'], (int)$l['id'], $uid, 'confirm', (string)$x['name']); log_activity('xl.join', (string)$l['sys_name']);
    flash('success', t('رُبط حسابك، وفُتحت «%s».', $wn)); redirect(url('dashboard'));
}
auth_page(t('ربط حسابك'), function () use ($l, $wn, $t, $me) { ?>
  <p class="auth-lead"><?= e(t('يريد نظام %s فتح «%s» بحسابك هنا. هل توافق؟', $l['sys_name'], $wn)) ?></p>
  <p class="text-center text-sm text-ink-600" dir="ltr"><?= e($me['email']) ?></p>
  <form method="post" action="<?= e(url('link_enter')) ?>"><?= csrf_field() ?><input type="hidden" name="t" value="<?= e($t) ?>">
    <button name="answer" value="accept" class="btn-primary"><?= e(t('موافق، اربط حسابي')) ?></button><button name="answer" value="decline" class="btn-ghost"><?= e(t('رفض')) ?></button></form>
<?php });
