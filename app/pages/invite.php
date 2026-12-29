<?php
/** فتح لينك دعوة: يوافق أو يرفض */
header('Referrer-Policy: no-referrer'); // الرمز في العنوان: لا يخرج إلى موقع آخر
$pdo = db();
$token = preg_replace('/[^a-f0-9]/', '', (string)($_GET['t'] ?? $_POST['t'] ?? ''));

$st = $pdo->prepare("SELECT i.*, w.name AS ws_name, u.name AS by_name FROM workspace_invites i
    JOIN workspaces w ON w.id = i.workspace_id LEFT JOIN users u ON u.id = i.created_by
    WHERE i.token = ? AND i.expires_at > NOW() AND COALESCE(w.status, 'active') = 'active'");
$st->execute([$token]);
$inv = $token !== '' ? $st->fetch() : false;

if (!$inv) {
    unset($_SESSION['invite_token']);
    auth_page(t('لينك الدعوة'), function () {
        echo '<div class="auth-alert auth-alert--warn" role="alert">' . ui_icon('alert', 'auth-alert-i') . t('<p class="text-center text-sm text-slate-600">اللينك ده منتهي أو اتلغى. اطلب لينك جديد من صاحب الشركة.</p>') . '</div>';
        echo '<a href="' . e(url(current_user() ? 'dashboard' : 'login')) . '" class="btn-ghost">' . e(current_user() ? t('للصفحة الرئيسية') : t('تسجيل الدخول')) . '</a>';
    });
}

$me = current_user();
// رابط عام اكتمل عدده: يُقال قبل إنشاء حساب بلا فائدة، لا بعد الضغط على القبول
if (empty($inv['email']) && $inv['max_uses'] !== null && (int)$inv['uses'] >= (int)$inv['max_uses']) {
    $in = false; if ($me) { $st = $pdo->prepare("SELECT 1 FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'active'"); $st->execute([$inv['workspace_id'], $me['id']]); $in = (bool)$st->fetchColumn(); }
    if (!$in) {
        unset($_SESSION['invite_token']);
        auth_page(t('لينك الدعوة'), function () use ($me) {
            echo '<div class="auth-alert auth-alert--warn" role="alert">' . ui_icon('alert', 'auth-alert-i') . '<p>' . e(t('اكتمل عدد المنضمين بهذا الرابط. اطلب رابطًا جديدًا.')) . '</p></div>';
            echo '<a href="' . e(url($me ? 'dashboard' : 'login')) . '" class="btn-ghost">' . e($me ? t('للصفحة الرئيسية') : t('تسجيل الدخول')) . '</a>';
        });
    }
}
if (!$me) {
    // نفتكر اللينك لحد ما يسجل دخول أو يعمل حساب
    $_SESSION['invite_token'] = $token;
    auth_page(t('دعوة'), function () use ($inv) {
        ?>
        <p class="auth-lead"><b><?= e($inv['by_name'] ?: t('حد')) ?></b> <?= e(t('بيدعوك تنضم لشركة')) ?> <b><?= e($inv['ws_name']) ?></b> <?= e(t('كـ')) ?> <?= e(role_label($inv['role'], (int)$inv['workspace_id'])) ?></p>
    <p class="auth-hint"><?php if ($inv['email']): ?><?= e(t('الدعوة لبريد %s.', (string)$inv['email'])) ?> <?php endif; ?><?= e(t('تنتهي في %s.', fmt_date((string)$inv['expires_at'], 'd/m/Y'))) ?></p>
        <?php if (setting('maintenance', '0') === '1'): // لا حساب جديد أثناء الصيانة: تُقال هنا لا بعد الضغط ?><div class="auth-alert auth-alert--warn" role="status"><?= ui_icon('lock', 'auth-alert-i') ?><p><?= e((string)setting('maintenance_message', '') ?: t('المنصة في وضع الصيانة دلوقتي. جرب بعد شوية.')) ?></p></div>
        <?php else: ?><a href="<?= e(url('register')) ?>" class="btn-primary"><?= e(t('اعمل حساب')) ?></a><?php endif; ?>
        <a href="<?= e(url('login')) ?>" class="btn-ghost"><?= e(t('عندي حساب، سجل دخول')) ?></a>
        <?php
    });
}

// دعوة لإيميل معين: لازم يكون نفس الإيميل
if ($inv['email'] && strtolower($inv['email']) !== strtolower($me['email'])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['answer'] ?? '') === 'switch' && empty($_SESSION['impersonator'])) { // خروج ثم متابعة الدعوة نفسها
        log_activity('logout'); if (!empty($_SESSION['sk'])) sess_end_token((int)$me['id'], (string)$_SESSION['sk']);
        session_regenerate_id(true); $_SESSION = ['invite_token' => $token, 'login_email' => strtolower((string)$inv['email'])];
        setcookie('zin', '', ['expires' => time() - 3600, 'path' => '/']); redirect(url('login'));
    }
    unset($_SESSION['invite_token']);
    auth_page(t('دعوة'), function () use ($inv, $me, $token) {
        echo '<div class="auth-alert auth-alert--warn" role="alert">' . ui_icon('alert', 'auth-alert-i') . t('<p class="text-center text-sm text-slate-600">الدعوة دي متبعتة لإيميل تاني. انت داخل بـ <span dir="ltr">') . e($me['email']) . t('</span>. اخرج وادخل بالإيميل الصح، أو اطلب دعوة جديدة.</p>') . '</div>';
        if (empty($_SESSION['impersonator'])) echo '<form method="post">' . csrf_field() . '<input type="hidden" name="t" value="' . e($token) . '"><button name="answer" value="switch" class="btn-primary">' . e(t('اخرج وتابع ببريد الدعوة')) . '</button></form>';
        echo '<a href="' . e(url('dashboard')) . '" class="btn-ghost">' . e(t('للصفحة الرئيسية')) . '</a>';
    });
}

$st = $pdo->prepare("SELECT status FROM workspace_users WHERE workspace_id = ? AND user_id = ?");
$st->execute([$inv['workspace_id'], $me['id']]);
$status = $st->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    unset($_SESSION['invite_token']);
    if (($_POST['answer'] ?? '') === 'accept') {
        $rm = json_decode((string)setting('ws_removed_' . (int)$inv['workspace_id'], '[]'), true) ?: [];
        if ($status === false && isset($rm[(string)$me['id']]) && empty($inv['email'])) { flash('error', t('تم حذفك من هذه الشركة. اطلب دعوة جديدة باسمك.')); redirect(url('dashboard')); }
        if (isset($rm[(string)$me['id']]) && !($status === false && empty($inv['email']))) { setting_json_edit('ws_removed_' . (int)$inv['workspace_id'], function (array $r) use ($me) { unset($r[(string)$me['id']]); return $r; }); }
        if (empty($inv['email']) && $inv['role'] === 'owner') { flash('error', t('هذا الرابط لم يعد صالحًا. اطلب دعوة باسمك.')); redirect(url('dashboard')); }
        if (!valid_role((string)$inv['role'], (int)$inv['workspace_id'])) { flash('error', t('دور هذه الدعوة لم يعد موجودًا. اطلب دعوة جديدة.')); redirect(url('dashboard')); }
        if ($status !== 'active') inv_acc_join((int)$inv['workspace_id'], (int)$inv['id'], (int)$me['id'], $status === 'pending'); // قبل العضوية لا بعدها
        $pdo->beginTransaction(); // المقعد والعضوية معًا: فشل الإدراج لا يستهلك مقعدًا
        try {
        if ($status !== 'active' && empty($inv['email'])) { // الرابط العام: مقعد واحد لكل منضم (ومنهم من له دعوة معلّقة)، يُحجز ذرّيًّا
            $tk = $pdo->prepare('UPDATE workspace_invites SET uses = uses + 1 WHERE id = ? AND (max_uses IS NULL OR uses < max_uses)'); $tk->execute([(int)$inv['id']]);
            if (!$tk->rowCount()) { $pdo->rollBack(); flash('error', t('اكتمل عدد المنضمين بهذا الرابط. اطلب رابطًا جديدًا.')); redirect(url('dashboard')); }
        }
        if ($status === false) {
            $pdo->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status, invited_by) VALUES (?, ?, ?, 'active', ?)")
                ->execute([$inv['workspace_id'], $me['id'], $inv['role'], $inv['created_by']]);
        } else {
            $pdo->prepare("UPDATE workspace_users SET status = 'active', role = ? WHERE workspace_id = ? AND user_id = ? AND status <> 'active'")->execute([$inv['role'], $inv['workspace_id'], $me['id']]); // الدور اللي في الرابط
        }
        if ($inv['email']) {
            $pdo->prepare("DELETE FROM workspace_invites WHERE id = ?")->execute([$inv['id']]);
        }
        $pdo->commit();
        } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); flash('error', t('تعذر إتمام الانضمام. حاول مرة أخرى.')); redirect(url('dashboard')); }
        $_SESSION['ws'] = (int)$inv['workspace_id']; user_workspaces(true); // القائمة كانت متخزنة قبل الإضافة
        log_activity('invite.accept', $inv['ws_name'] . (empty($inv['email']) ? ' · link #' . (int)$inv['id'] : ''));
        flash('success', t('أهلاً بيك في %s.', $inv['ws_name']));
        redirect(url('dashboard'));
    }
    if (($_POST['answer'] ?? '') !== 'decline') { $_SESSION['invite_token'] = $token; redirect(url('invite', ['t' => $token])); } // زر من نافذة قديمة ليس رفضًا: لا تُلغى الدعوة إلا بضغطة «رفض»
    if ($status === 'pending' && !empty($inv['email'])) {
        $pdo->prepare("DELETE FROM workspace_users WHERE workspace_id = ? AND user_id = ?")->execute([$inv['workspace_id'], $me['id']]); acc_perm_put((int)$inv['workspace_id'], (int)$me['id'], []);
    }
    if (!empty($inv['email']) && !empty($inv['id'])) $pdo->prepare('DELETE FROM workspace_invites WHERE id = ?')->execute([(int)$inv['id']]); // دعوة باسمه: رفضها تتلغي
    flash('success', t('رفضت الدعوة.'));
    redirect(url('workspaces'));
}

if ($status === 'active') {
    unset($_SESSION['invite_token']);
    flash('success', t('انت عضو في %s أصلاً.', $inv['ws_name']));
    redirect(url((int)ws('id') === (int)$inv['workspace_id'] ? 'dashboard' : 'workspaces')); // فتح رابط لا يبدّل الشركة المفتوحة
}

auth_page(t('دعوة'), function () use ($inv, $token) {
    ?>
    <p class="auth-lead"><b><?= e($inv['by_name'] ?: t('حد')) ?></b> <?= e(t('بيدعوك تنضم لشركة')) ?> <b><?= e($inv['ws_name']) ?></b> <?= e(t('كـ')) ?> <?= e(role_label($inv['role'], (int)$inv['workspace_id'])) ?></p>
    <p class="auth-hint"><?php if ($inv['email']): ?><?= e(t('الدعوة لبريد %s.', (string)$inv['email'])) ?> <?php endif; ?><?= e(t('تنتهي في %s.', fmt_date((string)$inv['expires_at'], 'd/m/Y'))) ?></p>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="t" value="<?= e($token) ?>">
      <button name="answer" value="accept" class="btn-primary"><?= e(t('موافق، انضم')) ?></button>
      <button name="answer" value="decline" class="btn-ghost"><?= e(t('رفض')) ?></button>
    </form>
    <?php
});
