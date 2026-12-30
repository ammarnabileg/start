<?php
/** أول خطوة بعد الدخول: ربط رقم واتساب بالحساب. قابلة للتخطي، ثم تبقى متاحة من «حسابي» */
$me = current_user(); if (!$me) redirect(url('login'));
$uid = (int)$me['id'];
if (!empty($_SESSION['impersonator']) || !wa_agent_ready() || xl_made($uid)) redirect(url('dashboard'));
$step = empty($_GET['from']); $here = url('link_wa', $step ? [] : ['from' => 'account']);
$code = (string)($_SESSION['wl_code'] ?? '');
if (isset($_GET['wr'])) { session_write_close(); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); exit(json_encode(['s' => $code === '' ? 'expired' : wr_state($code)])); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = in_str($_POST, 'action', 10);
    if ($a === 'skip' || $a === 'done') { // «تخطَّ» لا يُسأل بعده مرة أخرى
        save_setting('wa_step_' . $uid, $a); $_SESSION['wa_step_ok'] = 1; unset($_SESSION['wl_code']);
        if (!$step) redirect(url('account'));
        after_login_redirect();
    }
    if ($a === 'new') { unset($_SESSION['wl_code']); redirect($here); }
    if ($a === 'rm') {
        $p = preg_replace('/\D+/', '', in_str($_POST, 'phone', 32));
        if (in_array($p, wr_saved($uid), true)) {
            db()->prepare('DELETE FROM user_phones WHERE user_id = ? AND phone = ?')->execute([$uid, $p]);
            $st = db()->prepare('SELECT id FROM wa_agent_links WHERE user_id = ? AND phone = ?'); $st->execute([$uid, $p]); foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $l) wa_agent_unlink((int)$l);
            log_activity('account.wa_unlink', '…' . substr($p, -4)); flash('success', t('أُلغي ربط الرقم.'));
        }
        redirect($here);
    }
    redirect($here);
}
$st = $code !== '' ? wr_state($code) : 'expired';
if ($st === 'expired') {
    if (throttle_count('wl', (string)$uid, 60) < 10) { throttle_hit('wl', (string)$uid); $code = $_SESSION['wl_code'] = wr_code('LNK', $uid); $st = 'wait'; }
    else flash('error', t('طلبات كثيرة. انتظر ساعة ثم حاول مرة أخرى.'));
}
$saved = wr_saved($uid);
auth_page(t('اربط واتساب بحسابك'), function () use ($code, $st, $here, $step, $saved) {
    foreach ($saved as $p): ?>
      <form method="post" class="auth-wr-num"><?= csrf_field() ?><input type="hidden" name="action" value="rm"><input type="hidden" name="phone" value="<?= e($p) ?>"><span><?= e(t('رقم مربوط:')) ?> <bdi dir="ltr">+<?= e($p) ?></bdi></span><button type="submit" class="auth-link"><?= e(t('إلغاء الربط')) ?></button></form>
    <?php endforeach;
    if ($code !== '') wr_box($code, $st, url('link_wa', ['wr' => 1]), [
        'sent' => ['success', 'check', t('تم ربط رقمك بحسابك. تستطيع الآن استعادة كلمة المرور من واتساب، وسؤال وكيل ungiz.com من المحادثة نفسها.')],
        'expired' => ['warn', 'alert', t('انتهت صلاحية هذا الكود. اطلب كودًا جديدًا.')]]); ?>
      <form method="post" data-wr="sent"<?= $st === 'sent' ? '' : ' hidden' ?>><?= csrf_field() ?><input type="hidden" name="action" value="done"><button type="submit" class="btn-primary"><?= e(t('المتابعة إلى المنصة')) ?></button></form>
      <form method="post" data-wr="expired"<?= $st === 'expired' ? '' : ' hidden' ?>><?= csrf_field() ?><input type="hidden" name="action" value="new"><button type="submit" class="btn-primary"><?= e(t('كود جديد')) ?></button></form>
      <?php if ($step): ?>
      <form method="post" data-wr="wait"<?= $st === 'sent' ? ' hidden' : '' ?>><?= csrf_field() ?><input type="hidden" name="action" value="skip"><button type="submit" class="btn-ghost"><?= e(t('تخطَّ هذه الخطوة')) ?></button></form>
      <p class="auth-alt" data-wr="wait"<?= $st === 'sent' ? ' hidden' : '' ?>><?= e(t('تستطيع ربطه لاحقًا من صفحة «حسابي».')) ?></p>
      <?php else: ?><p class="auth-alt" data-wr="wait"<?= $st === 'sent' ? ' hidden' : '' ?>><a href="<?= e(url('account')) ?>" class="auth-link"><?= e(t('العودة إلى حسابي')) ?></a></p><?php endif;
}, ['sub' => t('أرسل هذا الكود من واتساب ليُربط رقمك بحسابك. يفيدك في استعادة كلمة المرور، ومتابعة أرقام شركتك من هاتفك.'), 'tall' => true]);
