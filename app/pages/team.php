<?php
/** فريق الشركة المفتوحة: الأعضاء والدعوات (لصاحب الشركة) */
$pdo = db();
$me = current_user();
$w = current_workspace();
$wid = (int)$w['id'];
$newLink = $_SESSION['new_invite_link'] ?? null;
unset($_SESSION['new_invite_link']);

/** بعد نقل الملكية: هل الدور الجديد لسه بيدير الفريق؟ */
function can_after_transfer(string $role): bool
{
    return in_array('team.manage', role_permissions($role), true);
}

function invite_url(string $token): string
{
    return base_url() . '/' . url('invite', ['t' => $token]);
}

function make_invite(PDO $pdo, int $wid, ?string $email, string $role, int $by, int $days, ?int $max = null): string
{
    $token = bin2hex(random_bytes(24));
    $pdo->prepare("INSERT INTO workspace_invites (workspace_id, token, email, role, created_by, expires_at, max_uses) VALUES (?, ?, ?, ?, ?, NOW() + INTERVAL ? DAY, ?)")
        ->execute([$wid, $token, $email, $role, $by, $days, $max]);
    return $token;
}

// فحص تسريبات إيميلات الفريق (XposedOrNot، مجاني). إيميل واحد في كل طلب عشان حد الخدمة.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'breach') {
    header('Content-Type: application/json; charset=utf-8');
    if (!can('team.manage')) exit(json_encode(['ok' => false, 'error' => t('غير مسموح.')], JSON_UNESCAPED_UNICODE));
    $st = $pdo->prepare("SELECT u.email FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = ? AND u.id = ? AND wu.status = 'active'");
    $st->execute([$wid, (int)($_POST['uid'] ?? 0)]); $em = (string)$st->fetchColumn();
    if ($em === '') exit(json_encode(['ok' => false, 'error' => t('العضو غير موجود.')], JSON_UNESCAPED_UNICODE));
    $r = xon_email_breaches($em, !empty($_POST['fresh']));
    exit(json_encode($r['ok'] ? ['ok' => true, 'breaches' => $r['breaches']] : ['ok' => false, 'error' => t('تعذر الوصول إلى خدمة الفحص الآن. حاول لاحقًا.')], JSON_UNESCAPED_UNICODE));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $role = (string)($_POST['role'] ?? 'editor');
    if (!valid_role($role)) $role = 'editor';
    // مفيش حد يدعو أو يعيّن بصلاحيات أكتر من صلاحياته (إلا المالك)
    $myPerms = array_filter(all_permissions(), 'can');
    if (!is_ws_owner() && in_array($action, ['invite_email', 'invite_link'], true) && array_diff(role_permissions($role, (int)ws('id')), $myPerms)) { flash('error', t('لا يمكنك منح دور فيه صلاحيات أكثر من صلاحياتك.')); redirect(url('team')); }
    if ($role === 'owner' && !is_ws_owner()) $role = 'editor'; // صلاحية المالك يديها المالك بس
    $uid = (int)($_POST['user_id'] ?? 0);

    // إنشاء أو تعديل دور مخصص
    if ($action === 'acc_perm') {
        $uid = (int)($_POST['user_id'] ?? 0); $m = acc_perm_map();
        if ($uid === (int)$me['id']) { flash('error', t('لا يمكنك تعديل الحسابات المسموحة لنفسك.')); redirect(url('team')); }
        $tm = $pdo->prepare("SELECT role FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'active'"); $tm->execute([$wid, $uid]); $trole = $tm->fetchColumn();
        if ($trole === false || (!is_ws_owner() && ($trole === 'owner' || array_diff(role_permissions((string)$trole, $wid), role_permissions((string)ws('my_role'), $wid))))) { flash('error', t('مالكش صلاحية.')); redirect(url('team')); }
        $ids = array_values(array_filter(array_map('strval', (array)($_POST['accs'] ?? [])), function ($x) { return preg_match('/^[\w-]{1,64}$/', $x); }));
        if ($ids) $m[$uid] = $ids; else unset($m[$uid]);
        save_setting('acc_perm_' . $wid, json_encode($m));
        log_activity('team.acc_perm', $uid . ' ' . count($ids));
        flash('success', t('اتحفظت الحسابات المسموحة.'));
        redirect(url('team'));
    }
    if ($action === 'role_save') {
        $name = trim((string)($_POST['name'] ?? ''));
        $perms = array_values(array_intersect((array)($_POST['perms'] ?? []), all_permissions()));
        if (!is_ws_owner()) $perms = array_values(array_intersect($perms, role_permissions((string)ws('my_role'), $wid))); // مفيش ترقية لنفسك عن طريق دور جديد
        $rid = (int)($_POST['role_id'] ?? 0);
        if ($name === '') {
            flash('error', t('اكتب اسم الدور.'));
        } elseif ($rid) {
            if (!is_ws_owner()) { $rp = $pdo->prepare('SELECT permissions FROM workspace_roles WHERE id = ? AND workspace_id = ?'); $rp->execute([$rid, $wid]); if (array_diff((array)json_decode((string)$rp->fetchColumn(), true), role_permissions((string)ws('my_role'), $wid))) { flash('error', t('هذا الدور فيه صلاحيات أعلى من صلاحياتك.')); redirect(url('team') . '#roles'); } }
            $pdo->prepare("UPDATE workspace_roles SET name = ?, permissions = ? WHERE id = ? AND workspace_id = ?")->execute([mb_substr($name, 0, 80), json_encode($perms), $rid, $wid]);
            log_activity('team.role_update', $name);
            flash('success', t('اتحفظ الدور "%s".', $name));
        } else {
            $pdo->prepare("INSERT INTO workspace_roles (workspace_id, name, permissions) VALUES (?, ?, ?)")->execute([$wid, mb_substr($name, 0, 80), json_encode($perms)]);
            log_activity('team.role_create', $name);
            flash('success', t('اتعمل الدور "%s". تقدر تديه لأي عضو من القائمة.', $name));
        }
        redirect(url('team') . '#roles');
    }
    if ($action === 'role_delete') {
        $rid = (int)($_POST['role_id'] ?? 0);
        if (!is_ws_owner()) { $rp = $pdo->prepare('SELECT permissions FROM workspace_roles WHERE id = ? AND workspace_id = ?'); $rp->execute([$rid, $wid]); if (array_diff((array)json_decode((string)$rp->fetchColumn(), true), role_permissions((string)ws('my_role'), $wid))) { flash('error', t('هذا الدور فيه صلاحيات أعلى من صلاحياتك.')); redirect(url('team') . '#roles'); } }
        // دور مستخدم لا يُحذف: تحويل أصحابه إلى «محرر» قد يمنحهم صلاحيات لم تكن لهم
        $uq = $pdo->prepare("SELECT (SELECT COUNT(*) FROM workspace_users WHERE workspace_id = ? AND role = ?) + (SELECT COUNT(*) FROM workspace_invites WHERE workspace_id = ? AND role = ? AND expires_at > NOW())"); $uq->execute([$wid, 'r' . $rid, $wid, 'r' . $rid]); $inUse = (int)$uq->fetchColumn();
        if ($inUse) { flash('error', t('هذا الدور مستخدم لدى %s من الأعضاء والدعوات. انقلهم إلى دور آخر أولًا ثم احذفه.', $inUse)); redirect(url('team') . '#roles'); }
        $pdo->prepare("DELETE FROM workspace_roles WHERE id = ? AND workspace_id = ?")->execute([$rid, $wid]);
        log_activity('team.role_delete', (string)$rid);
        flash('success', t('حُذف الدور.'));
        redirect(url('team') . '#roles');
    }

    // نقل الملكية لعضو تاني (للمالك بس)
    if ($action === 'transfer') {
        $myNew = (string)($_POST['my_role'] ?? 'editor');
        if (!valid_role($myNew) || $myNew === 'owner') $myNew = 'editor';
        $st = $pdo->prepare("SELECT u.name, wu.role FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = ? AND wu.user_id = ? AND wu.status = 'active'");
        $st->execute([$wid, $uid]);
        $target = $st->fetch();
        if (!is_ws_owner()) {
            flash('error', t('نقل الملكية للمالك بس.'));
        } elseif (!$target || $uid === (int)$me['id']) {
            flash('error', t('اختار عضو نشط في الشركة.'));
        } elseif (empty($_POST['confirm'])) {
            flash('error', t('علّم على مربع التأكيد الأول.'));
        } elseif (!empty($_SESSION['impersonator'])) {
            flash('error', t('هذا الإجراء غير متاح أثناء الدخول بحساب مستخدم آخر.'));
        } elseif (!(function () use ($pdo, $me) { $q = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?'); $q->execute([$me['id']]); return password_verify((string)($_POST['current'] ?? ''), (string)$q->fetchColumn()); })()) {
            flash('error', t('كلمة المرور غير صحيحة.'));
        } else {
            $pdo->beginTransaction();
            try {
                $pdo->prepare("UPDATE workspace_users SET role = 'owner' WHERE workspace_id = ? AND user_id = ? AND status = 'active'")->execute([$wid, $uid]);
                $pdo->prepare("UPDATE workspace_users SET role = ? WHERE workspace_id = ? AND user_id = ?")->execute([$myNew, $wid, $me['id']]);
                $pdo->commit();
            } catch (Throwable $ex) { $pdo->rollBack(); flash('error', t('تعذر نقل الملكية، ولم يتغير شيء. حاول مرة أخرى.')); redirect(url('team') . '#transfer'); }
            log_activity('team.transfer_ownership', $target['name'] . ' (' . $uid . ')');
            flash('success', t('الملكية اتنقلت لـ %s.', $target['name']));
            redirect(url(can_after_transfer($myNew) ? 'team' : 'dashboard'));
        }
        redirect(url('team') . '#transfer');
    }

    if ($action === 'invite_email') {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', t('الإيميل مش صحيح.'));
            redirect(url('team'));
        }
        $st = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $st->execute([$email]);
        $existing = $st->fetchColumn();
        if ($existing) {
            $st = $pdo->prepare("SELECT status FROM workspace_users WHERE workspace_id = ? AND user_id = ?");
            $st->execute([$wid, $existing]);
            $status = $st->fetchColumn();
            if ($status === 'active') {
                flash('error', t('الشخص ده عضو في الشركة أصلاً.'));
            } elseif ($status === 'pending') {
                flash('error', t('اتبعتله دعوة قبل كده ولسه ما ردش.'));
            } else {
                $pdo->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status, invited_by) VALUES (?, ?, ?, 'pending', ?)")
                    ->execute([$wid, $existing, $role, $me['id']]);
                log_activity('team.invite', $email);
                flash('success', t('اتبعتت الدعوة. هتظهرله جوه البرنامج يوافق أو يرفض.'));
            }
        } else {
            $pdo->prepare("DELETE FROM workspace_invites WHERE workspace_id = ? AND email = ?")->execute([$wid, $email]);
            $token = make_invite($pdo, $wid, $email, $role, (int)$me['id'], 14);
            $_SESSION['new_invite_link'] = ['url' => invite_url($token), 'for' => $email];
            log_activity('team.invite', $email);
            flash('success', t('الإيميل ده مالوش حساب. ابعتله اللينك اللي تحت، ولما يعمل حساب بنفس الإيميل الدعوة هتظهرله.'));
        }
        redirect(url('team'));
    }

    if ($action === 'invite_link') {
        $days = in_array((int)($_POST['days'] ?? 7), [1, 7, 30], true) ? (int)$_POST['days'] : 7;
        if ($role === 'owner') { flash('error', t('لا يمكن إنشاء رابط عام بدور المالك. ادعُ الشخص ببريده ثم انقل الملكية إليه.')); redirect(url('team')); }
        $max = in_array((int)($_POST['max'] ?? 10), [1, 5, 10, 25, 100], true) ? (int)$_POST['max'] : 10;
        $token = make_invite($pdo, $wid, null, $role, (int)$me['id'], $days, $max);
        $_SESSION['new_invite_link'] = ['url' => invite_url($token), 'for' => null];
        log_activity('team.invite_link', $role);
        redirect(url('team'));
    }

    if ($action === 'revoke') {
        $iq = $pdo->prepare('SELECT role FROM workspace_invites WHERE id = ? AND workspace_id = ?'); $iq->execute([(int)$_POST['invite_id'], $wid]); $ir = $iq->fetchColumn(); if (!is_ws_owner() && ($ir === 'owner' || ($ir !== false && array_diff(role_permissions((string)$ir, $wid), role_permissions((string)ws('my_role'), $wid))))) { flash('error', t('مالكش صلاحية.')); redirect(url('team')); }
        $pdo->prepare("DELETE FROM workspace_invites WHERE id = ? AND workspace_id = ?")->execute([(int)$_POST['invite_id'], $wid]);
        flash('success', t('اتلغت الدعوة.'));
        redirect(url('team'));
    }

    if ($action === 'cancel_pending') {
        $iq = $pdo->prepare("SELECT role FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'pending'"); $iq->execute([$wid, $uid]); $ir = $iq->fetchColumn(); if (!is_ws_owner() && ($ir === 'owner' || ($ir !== false && array_diff(role_permissions((string)$ir, $wid), role_permissions((string)ws('my_role'), $wid))))) { flash('error', t('مالكش صلاحية.')); redirect(url('team')); }
        $pdo->prepare("DELETE FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'pending'")->execute([$wid, $uid]);
        flash('success', t('اتلغت الدعوة.'));
        redirect(url('team'));
    }

    if ($action === 'role' || $action === 'remove') {
        $st = $pdo->prepare("SELECT role FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'active'");
        $st->execute([$wid, $uid]);
        $current = $st->fetchColumn();
        $losingOwner = $current === 'owner' && ($action === 'remove' || $role !== 'owner');
        if ($current === 'owner' && !is_ws_owner()) {
            flash('error', t('مالك الشركة بس يقدر يغيّر دور مالك تاني أو يشيله.'));
        } elseif ($current === false) {
            flash('error', t('العضو ده مش موجود.'));
        } elseif ($losingOwner && owners_count($wid) <= 1) {
            flash('error', t('لازم يفضل صاحب شركة واحد على الأقل.'));
        } elseif (!is_ws_owner() && $current !== false && array_diff(role_permissions((string)$current, $wid), $myPerms)) {
            flash('error', t('لا يمكنك تعديل أو إزالة عضو لديه صلاحيات أكثر منك.'));
        } elseif ($action === 'role' && !is_ws_owner() && array_diff(role_permissions($role, $wid), $myPerms)) {
            flash('error', t('لا يمكنك منح دور فيه صلاحيات أكثر من صلاحياتك.'));
        } elseif ($action === 'role') {
            $pdo->prepare("UPDATE workspace_users SET role = ? WHERE workspace_id = ? AND user_id = ?")->execute([$role, $wid, $uid]);
            log_activity('team.role', $uid . ' ' . $role);
            flash('success', t('اتغيرت الصلاحية.'));
        } else {
            $pdo->prepare("DELETE FROM workspace_users WHERE workspace_id = ? AND user_id = ?")->execute([$wid, $uid]); $rm = json_decode((string)setting('ws_removed_' . $wid, '[]'), true) ?: []; $rm[(string)$uid] = 1; save_setting('ws_removed_' . $wid, json_encode($rm)); // لينك دعوة قديم مايرجعوش
            $apm = acc_perm_map(); if (isset($apm[$uid])) { unset($apm[$uid]); save_setting('acc_perm_' . $wid, json_encode($apm)); }
            log_activity('team.remove', (string)$uid);
            flash('success', t('اتشال من الشركة.'));
        }
        redirect(url($uid === (int)$me['id'] ? 'workspaces' : 'team'));
    }
}

$st = $pdo->prepare("SELECT u.id, u.name, u.email, wu.role, wu.status FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = ? ORDER BY wu.status, u.name");
$st->execute([$wid]);
$members = $st->fetchAll();
$st = $pdo->prepare("SELECT * FROM workspace_invites WHERE workspace_id = ? AND expires_at > NOW() ORDER BY created_at DESC");
$st->execute([$wid]);
$links = $st->fetchAll();
$pdo->exec("DELETE FROM workspace_invites WHERE expires_at < NOW()");
$act = [];
try {
    $st = $pdo->prepare("SELECT user_id, MAX(created_at) last_at, SUM(created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)) n7 FROM activity_log WHERE workspace_id = ? AND user_id IS NOT NULL GROUP BY user_id");
    $st->execute([$wid]);
    foreach ($st->fetchAll() as $r) $act[(int)$r['user_id']] = $r;
} catch (Throwable $ex) { $act = []; }

$zAccs = []; if (can('team.manage')) { try { $zt = zernio_or_null(); if ($zt) $zAccs = $zt->accounts(zernio_profile()); } catch (Throwable $e) {} }
render(t('فريق %s', $w['name']), 'team', function () use ($members, $links, $me, $newLink, $w, $act, $zAccs) {
    $select = function (bool $pub = false) {
        $h = '<select name="role" class="input">';
        foreach (role_options() as $k => $l) {
            if ($k === 'owner' && ($pub || !is_ws_owner())) continue;
            $h .= '<option value="' . e($k) . '"' . ($k === 'editor' ? ' selected' : '') . '>' . e($l) . '</option>';
        }
        return $h . '</select>';
    };
    if ($newLink): ?>
      <div class="bg-green-50 border border-green-200 rounded-xl p-5 mb-6">
        <p class="font-bold mb-2"><?= $newLink['for'] ? e(t('لينك الدعوة لـ %s. انسخه وابعته على واتساب:', $newLink['for'])) : e(t('رابط الدعوة. انسخه وأرسله عبر واتساب:')) ?></p>
        <div class="flex gap-2">
          <input readonly value="<?= e($newLink['url']) ?>" class="flex-1 border border-slate-300 rounded-lg px-3 py-2 text-sm bg-white" dir="ltr" id="newLink">
          <button type="button" data-copy="#newLink" class="btn-ghost"><?= e(t('نسخ')) ?></button>
          <a class="btn-primary !bg-[#25D366] hover:!bg-[#1ebe5b]" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode(t('انضم إلى فريق %s على المنصة من هذا الرابط:', $w['name']) . ' ' . $newLink['url']) ?>"><?= e(t('أرسل عبر واتساب')) ?></a>
        </div>
      </div>
    <?php endif; ?>

    <?php
    $activeN = count(array_filter($members, function ($m) { return $m['status'] === 'active'; }));
    $pendN = count($members) - $activeN;
    $live7 = count(array_filter($members, function ($m) use ($act) { return !empty($act[(int)$m['id']]['n7']); }));
    $ago = function (?string $at) {
        if (!$at) return t('لا يوجد نشاط مسجّل');
        $m = max(0, (int)round((time() - strtotime($at)) / 60));
        if ($m < 60) return t('آخر نشاط: قبل %s دقيقة', max(1, $m));
        if ($m < 1440) return t('آخر نشاط: قبل %s ساعة', (int)round($m / 60));
        return t('آخر نشاط: قبل %s يوم', (int)round($m / 1440));
    };
    ?>
    <div class="tmx-hero"><div><h2><?= e(t('فريق العمل')) ?></h2><p><?= e(t('أدر أعضاء فريقك وأدوارهم وصلاحياتهم ودعواتهم من مكان واحد.')) ?></p></div>
      <button type="button" class="btn-primary" data-tmx-inv><?= ui_icon('plus', 'w-4 h-4') ?><?= e(t('دعوة عضو')) ?></button></div>
    <div class="wsx-kpis">
      <?php foreach ([[t('أعضاء'), $activeN, ''], [t('بانتظار الموافقة'), $pendN, $pendN ? 'text-amber-700' : ''], [t('نشطون آخر 7 أيام'), $live7 . ' / ' . $activeN, ''], [t('روابط دعوة فعّالة'), count($links), count(array_filter($links, function ($l) { return !$l['email']; })) ? 'text-amber-700' : '']] as [$l, $v, $c]): ?>
        <div class="wsx-k"><b class="<?= $c ?>"><?= e((string)$v) ?></b><span><?= e($l) ?></span></div>
      <?php endforeach; ?>
    </div>

    <nav class="tmx-tabs" id="tmx-tabs">
      <button type="button" class="on" data-t="mem"><?= e(t('الأعضاء')) ?><em><?= $activeN ?></em></button>
      <button type="button" data-t="roles"><?= e(t('الأدوار والصلاحيات')) ?></button>
      <button type="button" data-t="inv"><?= e(t('روابط الدعوة')) ?><em><?= count($links) ?></em></button>
      <?php if (can('team.manage')): ?><button type="button" data-t="sec"><?= e(t('الأمان')) ?></button><?php endif; ?>
      <?php if (is_ws_owner()): ?><button type="button" data-t="own"><?= e(t('الملكية')) ?></button><?php endif; ?>
    </nav>
    <div>
      <div class="space-y-6">
        <div class="card overflow-hidden" data-tp="mem">
          <div class="px-5 py-4 border-b border-ink-100 flex flex-wrap items-center gap-2">
            <b class="text-ink-900 me-auto"><?= e(t('الأعضاء')) ?></b>
            <select id="tm-role" class="input !mt-0 !py-1.5 !w-auto text-sm"><option value=""><?= e(t('كل الأدوار')) ?></option><?php foreach (role_options() as $rk => $rl): ?><option value="<?= e($rk) ?>"><?= e($rl) ?></option><?php endforeach; ?><option value="pending"><?= e(t('بانتظار الموافقة')) ?></option></select>
            <input type="search" id="tm-q" class="input !mt-0 !py-1.5 text-sm w-full sm:w-56" placeholder="<?= e(t('ابحث بالاسم أو البريد…')) ?>">
          </div>
          <?php foreach ($members as $m): $self = (int)$m['id'] === (int)$me['id']; $a = $act[(int)$m['id']] ?? null; ?>
            <div class="tm-row px-5 py-4 border-b last:border-0 border-ink-100 flex flex-wrap items-center gap-3" data-q="<?= e(mb_strtolower($m['name'] . ' ' . $m['email'])) ?>" data-role="<?= e($m['status'] === 'pending' ? 'pending' : $m['role']) ?>">
              <span class="relative"><?= avatar(null, $m['name']) ?><?php if ($a && strtotime((string)$a['last_at']) > time() - 900): ?><span class="absolute -bottom-0.5 -end-0.5 w-3 h-3 rounded-full bg-lime-500 ring-2 ring-white" title="<?= e(t('نشط الآن')) ?>"></span><?php endif; ?></span>
              <div class="flex-1 min-w-[150px]">
                <div class="font-semibold text-ink-900"><?= e($m['name']) ?> <?= $self ? '<span class="text-xs text-ink-400">' . e(t('(أنت)')) . '</span>' : '' ?>
                  <?php if ($m['role'] === 'owner'): ?><span class="ms-1 rounded-full bg-amber-50 text-amber-700 text-[10px] px-2 py-0.5"><?= e(t('المالك')) ?></span><?php endif; ?></div>
                <div class="text-xs text-ink-500" dir="ltr" style="text-align:start"><?= e($m['email']) ?></div>
                <?php if ($m['status'] === 'active'): ?><div class="text-[11px] text-ink-400 mt-0.5"><?= e($ago($a['last_at'] ?? null)) ?><?php if (!empty($a['n7'])): ?> · <?= e(t('%s عملية في 7 أيام', (int)$a['n7'])) ?><?php endif; ?></div><?php endif; ?>
              </div>
              <?php if ($m['status'] === 'pending'): ?>
                <span class="text-xs bg-amber-100 text-amber-800 rounded-full px-2 py-1"><?= e(t('بانتظار الموافقة')) ?></span>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="cancel_pending"><input type="hidden" name="user_id" value="<?= (int)$m['id'] ?>">
                  <button class="text-sm text-red-600 rounded-lg px-3 py-1.5 hover:bg-red-50"><?= e(t('إلغاء الدعوة')) ?></button></form>
              <?php else: ?>
                <form method="post" class="flex gap-1"><?= csrf_field() ?><input type="hidden" name="action" value="role"><input type="hidden" name="user_id" value="<?= (int)$m['id'] ?>">
                  <select name="role" onchange="this.form.requestSubmit()" class="input !mt-0 !py-1.5 text-sm" <?= $m['role'] === 'owner' && !is_ws_owner() ? 'disabled' : '' ?>>
                    <?php foreach (role_options() as $rk => $rl): if ($rk === 'owner' && !is_ws_owner() && $m['role'] !== 'owner') continue; ?>
                      <option value="<?= e($rk) ?>" <?= $m['role'] === $rk ? 'selected' : '' ?>><?= e($rl) ?></option>
                    <?php endforeach; ?>
                  </select></form>
                <?php if (!$self && $m['role'] !== 'owner' && $zAccs): $ap = acc_perm_map()[(int)$m['id']] ?? []; ?>
                <details class="relative"><summary class="list-none cursor-pointer text-sm rounded-lg px-3 py-1.5 border border-ink-200 hover:bg-ink-50"><?= $ap ? e(t('%s حساب', count($ap))) : e(t('كل الحسابات')) ?> ▾</summary>
                  <form method="post" class="absolute end-0 z-20 mt-1 w-72 rounded-xl border border-ink-200 bg-white p-3 shadow-xl space-y-1.5"><?= csrf_field() ?><input type="hidden" name="action" value="acc_perm"><input type="hidden" name="user_id" value="<?= (int)$m['id'] ?>">
                    <p class="text-[11px] text-ink-500"><?= e(t('ينشر على هذه الحسابات فقط. اتركها كلها فارغة للسماح بكل الحسابات.')) ?></p>
                    <div class="max-h-56 overflow-y-auto space-y-1"><?php foreach ($zAccs as $za): ?><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="accs[]" value="<?= e($za['_id']) ?>" <?= in_array((string)$za['_id'], $ap, true) ? 'checked' : '' ?>><?= platform_icon((string)($za['platform'] ?? ''), 'w-4 h-4') ?><span class="truncate"><?= e($za['displayName'] ?? $za['username'] ?? '') ?></span></label><?php endforeach; ?></div>
                    <button class="btn-primary !py-1.5 !text-xs w-full"><?= e(t('حفظ')) ?></button></form></details>
                <?php endif; ?>
                <?php if (!$self): ?>
                <form method="post" data-confirm="<?= e(t('تشيل %s من الشركة؟', $m['name'])) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="user_id" value="<?= (int)$m['id'] ?>">
                  <button class="text-sm text-red-600 rounded-lg px-3 py-1.5 hover:bg-red-50"><?= e(t('إزالة')) ?></button></form>
                <?php endif; ?>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
          <p id="tm-none" class="p-6 text-center text-sm text-ink-500" style="display:none"><?= e(t('لا يوجد أعضاء مطابقون.')) ?></p>
        </div>

        <?php if (can('team.manage')): $actM = array_values(array_filter($members, function ($m) { return $m['status'] === 'active'; })); ?>
        <div class="card overflow-hidden" id="tm-br" data-tp="sec" hidden>
          <div class="px-5 py-4 border-b border-ink-100 flex flex-wrap items-center gap-2">
            <div class="me-auto"><b class="text-ink-900"><?= e(t('فحص تسريبات البريد')) ?></b><p class="text-xs text-ink-500 mt-0.5"><?= e(t('نتحقق هل ظهر بريد أي عضو في تسريبات بيانات معروفة. الفحص مجاني عبر XposedOrNot، ولا نرسل أي كلمات مرور.')) ?></p></div>
            <button type="button" class="btn-primary !py-1.5 text-sm" id="tm-br-go"><?= e(t('افحص الفريق')) ?></button>
          </div>
          <div class="divide-y divide-ink-100">
            <?php foreach ($actM as $m): ?>
              <div class="px-5 py-3 flex flex-wrap items-center gap-2 text-sm" data-br="<?= (int)$m['id'] ?>">
                <span class="font-medium text-ink-900"><?= e($m['name']) ?></span><span class="text-ink-500 text-xs" dir="ltr"><?= e($m['email']) ?></span>
                <span class="ms-auto text-xs text-ink-500" data-st><?= e(t('لم يُفحص')) ?></span>
                <div class="w-full hidden text-xs text-ink-600 leading-6" data-list></div>
              </div>
            <?php endforeach; ?>
          </div>
          <p class="px-5 py-3 text-xs text-ink-500 border-t border-ink-100"><?= e(t('إن ظهر بريد في تسريب: غيّر كلمة مرور هذا الحساب في كل موقع استُخدمت فيه، وفعّل التحقق بخطوتين.')) ?></p>
        </div>
        <script>
        (function () {
          var go = document.getElementById('tm-br-go'); if (!go) return;
          var T = <?= json_encode(['csrf' => csrf_token(), 'url' => url('team'), 'wait' => t('جارٍ الفحص…'), 'clean' => t('✓ لم يظهر في أي تسريب'), 'hit' => t('⚠ ظهر في %s تسريب'), 'err' => t('تعذر الفحص')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
          go.onclick = function () {
            var rows = [].slice.call(document.querySelectorAll('#tm-br [data-br]')), i = 0; go.disabled = true;
            (function next() {
              if (i >= rows.length) { go.disabled = false; return; }
              var r = rows[i++], st = r.querySelector('[data-st]'), li = r.querySelector('[data-list]'); st.textContent = T.wait; st.style.color = '';
              var fd = new FormData(); fd.append('_csrf', T.csrf); fd.append('action', 'breach'); fd.append('uid', r.dataset.br);
              fetch(T.url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (x) { return x.json(); }).then(function (j) {
                if (!j.ok) { st.textContent = j.error || T.err; st.style.color = '#b45309'; }
                else if (!j.breaches.length) { st.textContent = T.clean; st.style.color = '#147A4D'; li.classList.add('hidden'); }
                else { st.textContent = T.hit.replace('%s', j.breaches.length); st.style.color = '#dc2626'; li.textContent = j.breaches.join(' · '); li.classList.remove('hidden'); }
              }).catch(function () { st.textContent = T.err; }).then(function () { setTimeout(next, 1100); });
            })();
          };
        })();
        </script>
        <?php endif; ?>

        <?php /* مين يقدر يعمل إيه - مقارنة سريعة للأدوار */
        $matrixRoles = [['owner', t('صاحب الشركة'), all_permissions()], ['editor', t('محرر'), editor_permissions()]];
        foreach (workspace_roles() as $rk => $r) $matrixRoles[] = [$rk, $r['name'], $r['permissions']];
        ?>
        <div class="card overflow-hidden" data-tp="roles" hidden>
          <div class="px-5 py-4 border-b border-ink-100"><b class="text-ink-900"><?= e(t('من يستطيع ماذا')) ?></b><p class="text-xs text-ink-500 mt-0.5"><?= e(t('عدد الصلاحيات لكل دور في كل قسم. اضغط على القسم لعرض التفاصيل.')) ?></p></div>
          <div class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead><tr class="text-xs text-ink-500 bg-ink-50"><th class="text-start font-medium px-4 py-2"><?= e(t('القسم')) ?></th><?php foreach ($matrixRoles as $r): ?><th class="font-medium px-3 py-2 whitespace-nowrap"><?= e($r[1]) ?></th><?php endforeach; ?></tr></thead>
              <tbody>
                <?php foreach (permission_catalog() as $group => $perms): ?>
                  <tr class="border-t border-ink-100 cursor-pointer hover:bg-ink-50 tm-grp">
                    <td class="px-4 py-2 font-medium text-ink-800"><span class="tm-chev inline-block transition-transform text-ink-400 me-1">›</span><?= e($group) ?></td>
                    <?php foreach ($matrixRoles as $r): $n = count(array_intersect(array_keys($perms), $r[2])); $all = $n === count($perms); ?>
                      <td class="px-3 py-2 text-center"><span class="inline-block min-w-[3rem] rounded-full px-2 py-0.5 text-xs <?= $all ? 'bg-lime-50 text-lime-700' : ($n ? 'bg-amber-50 text-amber-700' : 'bg-ink-50 text-ink-400') ?>"><?= $all ? '✓' : $n . '/' . count($perms) ?></span></td>
                    <?php endforeach; ?>
                  </tr>
                  <?php foreach ($perms as $pk => $pl): ?>
                    <tr class="tm-perm border-t border-ink-50 text-xs" style="display:none"><td class="ps-9 pe-4 py-1.5 text-ink-600"><?= e($pl) ?></td>
                      <?php foreach ($matrixRoles as $r): ?><td class="text-center"><?= in_array($pk, $r[2], true) ? '<span class="text-lime-600">✓</span>' : '<span class="text-ink-300">-</span>' ?></td><?php endforeach; ?></tr>
                  <?php endforeach; ?>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>

        <!-- الأدوار والصلاحيات -->
        <div class="card" id="roles" data-tp="roles" hidden>
          <div class="px-5 py-4 border-b border-ink-200 flex items-center justify-between gap-3">
            <div><b class="text-ink-900"><?= e(t('الأدوار والصلاحيات')) ?></b>
              <p class="text-xs text-ink-500 mt-0.5"><?= e(t('أنشئ أدوارًا بأسماء من اختيارك، وحدّد لكل دور ما يستطيع فعله.')) ?></p></div>
          </div>
          <?php
            $catalog = permission_catalog();
            $counts = [];
            foreach ($members as $m) { if ($m['status'] === 'active') $counts[$m['role']] = ($counts[$m['role']] ?? 0) + 1; }
            $roleRows = [['owner', t('صاحب الشركة'), all_permissions(), true], ['editor', t('محرر'), editor_permissions(), true]];
            foreach (workspace_roles() as $rk => $r) $roleRows[] = [$rk, $r['name'], $r['permissions'], false, (int)$r['id']];
          ?>
          <?php foreach ($roleRows as $row): [$rk, $rname, $rperms, $builtin] = $row; $rid = $row[4] ?? 0; ?>
            <details class="border-b border-ink-100 last:border-0 group">
              <summary class="px-5 py-3 flex items-center gap-3 cursor-pointer hover:bg-ink-50">
                <span class="w-8 h-8 rounded-lg <?= $rk === 'owner' ? 'bg-amber-50 text-amber-700' : 'bg-brand-50 text-brand-700' ?> flex items-center justify-center text-sm font-semibold"><?= e(mb_substr($rname, 0, 1)) ?></span>
                <span class="flex-1 min-w-0">
                  <span class="block font-medium text-ink-900"><?= e($rname) ?> <?php if ($builtin): ?><span class="badge ms-1"><?= e(t('جاهز')) ?></span><?php endif; ?></span>
                  <span class="block text-xs text-ink-500"><?= e(t('%s صلاحية · %s عضو', count($rperms), (int)($counts[$rk] ?? 0))) ?></span>
                </span>
                <svg class="w-4 h-4 text-ink-400 transition group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></svg>
              </summary>
              <form method="post" class="px-5 pb-5 pt-2 space-y-4">
                <?= csrf_field() ?><input type="hidden" name="action" value="role_save"><input type="hidden" name="role_id" value="<?= (int)$rid ?>">
                <?php if (!$builtin): ?>
                  <label class="block max-w-sm"><span class="label"><?= e(t('اسم الدور')) ?></span><input name="name" value="<?= e($rname) ?>" required maxlength="80" class="input"></label>
                <?php endif; ?>
                <div class="grid sm:grid-cols-2 gap-4">
                  <?php foreach ($catalog as $group => $perms): ?>
                    <fieldset>
                      <legend class="text-xs font-semibold text-ink-500 mb-2"><?= e($group) ?></legend>
                      <?php foreach ($perms as $pk => $pl): ?>
                        <label class="flex items-start gap-2 py-1 text-sm <?= $builtin ? 'opacity-80' : 'cursor-pointer' ?>">
                          <input type="checkbox" name="perms[]" value="<?= e($pk) ?>" class="mt-0.5 w-4 h-4" <?= in_array($pk, $rperms, true) ? 'checked' : '' ?> <?= $builtin ? 'disabled' : '' ?>>
                          <span class="text-ink-700"><?= e($pl) ?></span>
                        </label>
                      <?php endforeach; ?>
                    </fieldset>
                  <?php endforeach; ?>
                </div>
                <?php if (!$builtin): ?>
                  <div class="flex items-center gap-3">
                    <button class="btn-primary"><?= e(t('حفظ الدور')) ?></button>
                    <button formaction="<?= e(url('team')) ?>" name="action" value="role_delete" class="text-sm text-red-600 hover:underline" data-confirm="<?= e(t('حذف الدور "%s"؟ الأعضاء اللي عليه هيبقوا محررين.', $rname)) ?>"><?= e(t('حذف الدور')) ?></button>
                  </div>
                <?php else: ?>
                  <p class="text-xs text-ink-500"><?= e($rk === 'owner' ? t('للمالك كل الصلاحيات دائمًا.') : t('لا يمكن تعديل الدور الجاهز. أنشئ دورًا جديدًا إن احتجت صلاحيات مختلفة.')) ?></p>
                <?php endif; ?>
              </form>
            </details>
          <?php endforeach; ?>
          <details class="group" <?= workspace_roles() ? '' : 'open' ?>>
            <summary class="px-5 py-3 cursor-pointer link text-sm"><?= e(t('+ دور جديد')) ?></summary>
            <form method="post" class="px-5 pb-5 space-y-4">
              <?= csrf_field() ?><input type="hidden" name="action" value="role_save">
              <label class="block max-w-sm"><span class="label"><?= e(t('اسم الدور')) ?></span><input name="name" required maxlength="80" class="input" placeholder="<?= e(t('مثلًا: خدمة العملاء')) ?>"></label>
              <div class="grid sm:grid-cols-2 gap-4">
                <?php foreach ($catalog as $group => $perms): ?>
                  <fieldset>
                    <legend class="text-xs font-semibold text-ink-500 mb-2 flex items-center gap-2"><?= e($group) ?>
                      <button type="button" class="link text-[11px]" onclick="this.closest('fieldset').querySelectorAll('input').forEach(function(i){i.checked=true})"><?= e(t('الكل')) ?></button></legend>
                    <?php foreach ($perms as $pk => $pl): ?>
                      <label class="flex items-start gap-2 py-1 text-sm cursor-pointer"><input type="checkbox" name="perms[]" value="<?= e($pk) ?>" class="mt-0.5 w-4 h-4"><span class="text-ink-700"><?= e($pl) ?></span></label>
                    <?php endforeach; ?>
                  </fieldset>
                <?php endforeach; ?>
              </div>
              <button class="btn-primary"><?= e(t('إنشاء الدور')) ?></button>
            </form>
          </details>
        </div>

        <?php $others = array_values(array_filter($members, function ($m) use ($me) { return $m['status'] === 'active' && (int)$m['id'] !== (int)$me['id']; }));
          if (is_ws_owner() && $others): ?>
        <!-- نقل الملكية -->
        <form method="post" class="card p-5 space-y-4 border-amber-200" id="transfer" data-tp="own" hidden data-confirm="<?= e(t('متأكد إنك عاوز تنقل ملكية %s؟', $w['name'])) ?>">
          <?= csrf_field() ?><input type="hidden" name="action" value="transfer">
          <div><b class="text-ink-900"><?= e(t('نقل ملكية الشركة')) ?></b>
            <p class="text-xs text-ink-500 mt-0.5"><?= e(t('سيصبح العضو الذي تختاره مالك الشركة، وستأخذ أنت الدور الذي تحدّده أدناه.')) ?></p></div>
          <div class="grid sm:grid-cols-2 gap-3">
            <label class="block"><span class="label"><?= e(t('المالك الجديد')) ?></span>
              <select name="user_id" class="input"><?php foreach ($others as $m): ?><option value="<?= (int)$m['id'] ?>"><?= e($m['name']) ?> · <?= e(role_label($m['role'])) ?></option><?php endforeach; ?></select></label>
            <label class="block"><span class="label"><?= e(t('دورك بعد النقل')) ?></span>
              <select name="my_role" class="input"><?php foreach (role_options() as $rk => $rl): if ($rk === 'owner') continue; ?><option value="<?= e($rk) ?>"><?= e($rl) ?></option><?php endforeach; ?></select></label>
          </div>
          <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirm" value="1" class="mt-0.5 w-4 h-4"> <span><?= e(t('أفهم أنني سأفقد صلاحيات المالك، وأن المالك الجديد وحده يستطيع إعادتها إليّ.')) ?></span></label>
          <label class="block max-w-sm"><span class="label"><?= e(t('كلمة مرورك للتأكيد')) ?></span><input type="password" name="current" required autocomplete="current-password" class="input" dir="ltr"></label>
          <button class="btn-ghost text-amber-700"><?= e(t('نقل الملكية')) ?></button>
        </form>
        <?php endif; ?>

        <div data-tp="inv" hidden><?php if (!$links): ?><div class="card p-10 text-center text-sm text-ink-500"><?= e(t('لا توجد روابط دعوة فعّالة.')) ?></div><?php endif; ?></div>
        <?php if ($links): ?>
        <div class="card overflow-hidden" data-tp="inv" hidden>
          <div class="px-5 py-4 border-b border-slate-200 font-bold"><?= e(t('روابط الدعوة الفعّالة')) ?></div>
          <?php foreach ($links as $l): $id = 'inv' . (int)$l['id']; ?>
            <div class="px-5 py-3 border-b last:border-0 border-slate-100 flex flex-wrap items-center gap-2 text-sm">
              <div class="flex-1 min-w-[180px]">
                <?= $l['email'] ? t('لـ <span dir="ltr">') . e($l['email']) . '</span>' : t('رابط عام (لأي شخص لديه الرابط)') ?> · <?= e(role_label($l['role'])) ?>
                <?php $dl = max(0, (int)ceil((strtotime($l['expires_at']) - time()) / 86400)); ?>
                <div class="text-xs <?= $dl <= 1 ? 'text-amber-700' : 'text-ink-500' ?>"><?= e(t('متبقٍّ %s يوم', $dl)) ?> · <?= e(substr($l['expires_at'], 0, 10)) ?><?php if (!$l['email']): ?> · <?= e($l['max_uses'] ? t('انضم %s من %s', (int)$l['uses'], (int)$l['max_uses']) : t('انضم %s · بلا حد', (int)$l['uses'])) ?> · <span class="text-amber-700"><?= e(t('يدخل أي شخص لديه الرابط')) ?></span><?php endif; ?></div>
              </div>
              <?php $lOk = is_ws_owner() || ($l['role'] !== 'owner' && !array_diff(role_permissions((string)$l['role'], (int)ws('id')), array_filter(all_permissions(), 'can'))); if (!$lOk): ?><span class="text-xs text-ink-500"><?= e(t('دور هذا الرابط أعلى من دورك، فلا يظهر لك.')) ?></span></div><?php continue; endif; ?>
              <input type="hidden" id="<?= $id ?>" value="<?= e(invite_url($l['token'])) ?>">
              <button type="button" data-copy="#<?= $id ?>" class="btn-ghost !py-1.5 text-xs"><?= e(t('نسخ الرابط')) ?></button>
              <a class="btn-ghost !py-1.5 text-xs" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode(t('انضم إلى فريق %s على المنصة من هذا الرابط:', $w['name']) . ' ' . invite_url($l['token'])) ?>"><?= e(t('واتساب')) ?></a>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="revoke"><input type="hidden" name="invite_id" value="<?= (int)$l['id'] ?>">
                <button class="text-red-600 rounded-lg px-3 py-1.5 hover:bg-red-50"><?= e(t('إلغاء')) ?></button></form>
            </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>

      <dialog id="tmx-dlg" class="wsx-dlg"><div class="p-6 space-y-4"><button type="button" class="wsx-x" data-tmx-close aria-label="<?= e(t('إغلاق')) ?>">✕</button>
        <h2 class="font-bold text-lg text-ink-900"><?= e(t('دعوة عضو جديد')) ?></h2>
        <div class="wsx-seg" id="tmx-iseg"><button type="button" class="on" data-i="e"><?= e(t('بالبريد')) ?></button><button type="button" data-i="l"><?= e(t('رابط عام')) ?></button></div>
        <form method="post" class="space-y-3" data-i="e" data-no-ajax>
          <?= csrf_field() ?><input type="hidden" name="action" value="invite_email">
          <h2 class="font-bold text-ink-900"><?= e(t('دعوة بالبريد')) ?></h2>
          <input name="email" type="email" required placeholder="<?= e(t('البريد الإلكتروني')) ?>" class="input" dir="ltr">
          <?= $select() ?>
          <p class="tm-rdesc text-[11px] text-ink-500"></p>
          <button class="btn-primary w-full"><?= e(t('إرسال الدعوة')) ?></button>
          <p class="text-xs text-ink-500"><?= e(t('إن كان لديه حساب فستظهر له الدعوة داخل المنصة، وإلا فسيظهر لك رابط ترسله إليه.')) ?></p>
        </form>

        <form method="post" class="space-y-3" data-i="l" hidden data-no-ajax>
          <?= csrf_field() ?><input type="hidden" name="action" value="invite_link">
          <h2 class="font-bold text-ink-900"><?= e(t('رابط دعوة عام')) ?></h2>
          <?= $select(true) ?>
          <p class="tm-rdesc text-[11px] text-ink-500"></p>
          <select name="days" class="input">
            <option value="1"><?= e(t('صالح يوم واحد')) ?></option><option value="7" selected><?= e(t('صالح أسبوع')) ?></option><option value="30"><?= e(t('صالح شهر')) ?></option>
          </select>
          <select name="max" class="input" aria-label="<?= e(t('أقصى عدد للمنضمين')) ?>">
            <?php foreach ([1, 5, 10, 25, 100] as $mx): ?><option value="<?= $mx ?>" <?= $mx === 10 ? 'selected' : '' ?>><?= e(t('حتى %s منضم', $mx)) ?></option><?php endforeach; ?>
          </select>
          <button class="btn-ghost w-full"><?= e(t('إنشاء الرابط')) ?></button>
          <p class="text-xs text-ink-500"><?= e(t('يستطيع أي شخص لديه الرابط الانضمام إلى الشركة، فأرسله لمن تثق بهم فقط وألغِه عند الانتهاء.')) ?></p>
        </form>
      </div></dialog>
    </div>
    <?php $rc = []; foreach ($matrixRoles as $r) $rc[$r[0]] = t('%s صلاحية من %s', count($r[2]), count(all_permissions())); ?>
    <script>
    (function () {
      var q = document.getElementById('tm-q'), rl = document.getElementById('tm-role'), RC = <?= json_encode($rc, JSON_UNESCAPED_UNICODE) ?>;
      function f() {
        var s = (q.value || '').trim().toLowerCase(), r = rl.value, n = 0;
        document.querySelectorAll('.tm-row').forEach(function (x) { var ok = (!s || x.dataset.q.indexOf(s) > -1) && (!r || x.dataset.role === r); x.style.display = ok ? '' : 'none'; if (ok) n++; });
        document.getElementById('tm-none').style.display = n ? 'none' : '';
      }
      // الحفاظ على البحث/الفلتر ومكان التمرير بعد تغيير الدور (اللي بيعمل إعادة تحميل)
      var SK = 'tm-filter';
      function saveF(extra) { try { sessionStorage.setItem(SK, JSON.stringify(Object.assign({ q: q.value, r: rl.value }, extra || {}))); } catch (e) {} }
      q.addEventListener('input', function () { f(); saveF(); });
      rl.addEventListener('change', function () { f(); saveF(); });
      document.addEventListener('change', function (e) { if (e.target.matches && e.target.matches('select[name="role"]')) saveF({ y: window.scrollY || window.pageYOffset || 0 }); }, true);
      try { var st = JSON.parse(sessionStorage.getItem(SK) || 'null'); if (st) { if (st.q) q.value = st.q; if (st.r) rl.value = st.r; if (st.q || st.r) f(); if (st.y != null) { window.scrollTo(0, st.y); saveF(); } } } catch (e) {}
      var tb = document.getElementById('tmx-tabs');
      function tab(k) { tb.querySelectorAll('[data-t]').forEach(function (b) { b.classList.toggle('on', b.dataset.t === k); }); document.querySelectorAll('[data-tp]').forEach(function (x) { x.hidden = x.dataset.tp !== k; }); try { history.replaceState(null, '', '#' + k); } catch (e) {} }
      tb.addEventListener('click', function (e) { var b = e.target.closest('[data-t]'); if (b) tab(b.dataset.t); });
      var h = (location.hash || '').slice(1); if (h === 'roles' || h === 'transfer') tab(h === 'transfer' ? 'own' : 'roles'); else if (tb.querySelector('[data-t="' + h + '"]')) tab(h);
      var dl = document.getElementById('tmx-dlg');
      document.querySelectorAll('[data-tmx-inv]').forEach(function (b) { b.addEventListener('click', function () { dl.showModal(); }); });
      dl.querySelector('[data-tmx-close]').addEventListener('click', function () { dl.close(); });
      dl.addEventListener('click', function (e) { if (e.target === dl) dl.close(); });
      var is = document.getElementById('tmx-iseg'); is.addEventListener('click', function (e) { var b = e.target.closest('[data-i]'); if (!b) return; is.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x === b); }); dl.querySelectorAll('form[data-i]').forEach(function (f) { f.hidden = f.dataset.i !== b.dataset.i; }); });
      document.querySelectorAll('.tm-grp').forEach(function (g) {
        g.addEventListener('click', function () {
          var open = g.dataset.open !== '1'; g.dataset.open = open ? '1' : '';
          g.querySelector('.tm-chev').style.transform = open ? 'rotate(90deg)' : '';
          for (var r = g.nextElementSibling; r && r.classList.contains('tm-perm'); r = r.nextElementSibling) r.style.display = open ? '' : 'none';
        });
      });
      // وصف الدور تحت اختيار الدعوة
      document.querySelectorAll('.tm-rdesc').forEach(function (p) {
        var sel = p.previousElementSibling; if (!sel || sel.tagName !== 'SELECT') return;
        var upd = function () { p.textContent = RC[sel.value] || ''; }; sel.addEventListener('change', upd); upd();
      });
    })();
    </script>
    <?php
});
