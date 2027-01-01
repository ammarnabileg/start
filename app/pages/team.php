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

function team_mail(string $to, string $subject, string $line, string $href, string $btn): bool
{
    try {
        send_mail($to, $subject, '<div dir="' . (lang() === 'ar' ? 'rtl' : 'ltr') . '" style="font-family:Tahoma,Arial,sans-serif;font-size:15px;line-height:1.8;color:#1f2937"><p>' . e($line) . '</p><p><a href="' . e($href) . '" style="display:inline-block;background:#111827;color:#ffffff;border-radius:10px;padding:10px 18px;text-decoration:none">' . e($btn) . '</a></p></div>');
        return true;
    } catch (Throwable $e) { return false; }
}
function team_notify(int $uid, $body): void
{
    try { if (function_exists('crm_notify')) crm_notify($uid, null, 'team', $body); } catch (Throwable $e) {}
}

/** لغة الشركة للرسائل التي يستلمها غيري */
function team_lang(int $wid): string
{
    $l = (string)setting('ws_lang_' . $wid, '');
    return $l !== '' ? $l : lang();
}
/** دور لا يُعطى برابط عام: يدير الفريق أو إعدادات الشركة */
function role_public_ok(string $role, int $wid): bool
{
    return $role !== 'owner' && !array_intersect(['team.manage', 'settings.manage'], role_permissions($role, $wid));
}

function invite_url(string $token): string
{
    return clean_url(base_url() . '/' . url('invite', ['t' => $token]));
}

function make_invite(PDO $pdo, int $wid, ?string $email, string $role, int $by, int $days, ?int $max = null, array $accs = []): string
{
    $token = bin2hex(random_bytes(24));
    $pdo->prepare("INSERT INTO workspace_invites (workspace_id, token, email, role, created_by, expires_at, max_uses) VALUES (?, ?, ?, ?, ?, NOW() + INTERVAL ? DAY, ?)")
        ->execute([$wid, $token, $email, $role, $by, $days, $max]);
    if ($accs) inv_acc_put($wid, (int)$pdo->lastInsertId(), $accs); // الرمز لم يخرج بعد، فلا أحد يستعمله بلا قيده
    return $token;
}

// فحص تسريبات إيميلات الفريق (XposedOrNot، مجاني). إيميل واحد في كل طلب عشان حد الخدمة.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'breach') {
    header('Content-Type: application/json; charset=utf-8');
    if (!can('team.manage')) exit(json_encode(['ok' => false, 'error' => t('غير مسموح.')], JSON_UNESCAPED_UNICODE));
    $st = $pdo->prepare("SELECT u.email FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = ? AND u.id = ? AND wu.status = 'active'");
    $st->execute([$wid, (int)($_POST['uid'] ?? 0)]); $em = (string)$st->fetchColumn();
    if ($em === '') exit(json_encode(['ok' => false, 'error' => t('العضو غير موجود.')], JSON_UNESCAPED_UNICODE));
    $bh = array_values(array_filter((array)($_SESSION['breach_t'] ?? []), function ($x) { return $x > time() - 3600; }));
    if (count($bh) >= 200) exit(json_encode(['ok' => false, 'error' => t('أجريت فحوصات كثيرة. حاول بعد ساعة.')], JSON_UNESCAPED_UNICODE));
    $bh[] = time(); $_SESSION['breach_t'] = $bh;
    $r = xon_email_breaches($em); // النتيجة محفوظة 7 أيام
    exit(json_encode($r['ok'] ? ['ok' => true, 'breaches' => $r['breaches']] : ['ok' => false, 'error' => t('تعذر الوصول إلى خدمة الفحص الآن. حاول لاحقًا.')], JSON_UNESCAPED_UNICODE));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $role = (string)($_POST['role'] ?? '');
    if (!valid_role($role)) {
        if (in_array($action, ['role', 'invite_email', 'invite_link'], true)) { flash('error', $role === '' ? t('اختر الدور أولًا. إن لم تجد أدوارًا فأنشئ دورًا من تبويب «الأدوار».') : t('هذا الدور لم يعد موجودًا. حدّث الصفحة واختر دورًا آخر.')); redirect(url('team')); }
        $role = '';
    }
    // منح الملكية يعطي حق إزالة المالك الحالي، فيشترط ما يشترطه نقلها
    $pwOk = function () use ($me) { if (!empty($_SESSION['impersonator'])) return false; $q = db()->prepare('SELECT password_hash FROM users WHERE id = ?'); $q->execute([$me['id']]); return password_verify((string)($_POST['current'] ?? ''), (string)$q->fetchColumn()); };
    // مفيش حد يدعو أو يعيّن بصلاحيات أكتر من صلاحياته (إلا المالك)
    $myPerms = array_filter(all_permissions(), 'can');
    $myRt = is_ws_owner() ? null : (rt_map($wid)[(int)$me['id']] ?? null); if ($myRt) $myPerms = array_intersect($myPerms, role_permissions((string)$myRt['role_back'], $wid)); // حامل دور مؤقت لا يمنح أكثر من دوره الأصلي: ما يمنحه يبقى بعد انتهاء دوره
    if (!is_ws_owner() && in_array($action, ['invite_email', 'invite_link'], true) && array_diff(role_permissions($role, (int)ws('id')), $myPerms)) { flash('error', t('لا يمكنك منح دور فيه صلاحيات أكثر من صلاحياتك.')); redirect(url('team')); }
    if ($role === 'owner' && !is_ws_owner()) { if (in_array($action, ['role', 'invite_email', 'invite_link'], true)) { flash('error', t('لا يمكنك منح دور فيه صلاحيات أكثر من صلاحياتك.')); redirect(url('team')); } $role = ''; } // الملكية يمنحها المالك وحده
    $uid = (int)($_POST['user_id'] ?? 0);
    $above = function ($r) use ($wid, $myPerms) { return !is_ws_owner() && ($r === 'owner' || ($r !== false && array_diff(role_permissions((string)$r, $wid), $myPerms))); };
    // حد أقصى للدعوات في الساعة حتى لا تُستعمل المنصة للإرسال العشوائي
    if (in_array($action, ['invite_email', 'resend'], true)) { // ما يرسل بريدًا فقط، ويُحسب للشركة ولصاحب الحساب معًا
        try { $rq = $pdo->prepare("SELECT COUNT(*) FROM activity_log WHERE (workspace_id = ? OR user_id = ?) AND action IN ('team.invite','team.resend') AND created_at > NOW() - INTERVAL 1 HOUR"); $rq->execute([$wid, (int)$me['id']]);
            if ((int)$rq->fetchColumn() >= 30) { flash('error', t('وصلت إلى حد الدعوات في الساعة (30). حاول بعد قليل.')); redirect(url('team') . '#inv'); } } catch (Throwable $ex) { flash('error', t('تعذر التحقق من حد الدعوات الآن. حاول بعد قليل.')); redirect(url('team') . '#inv'); }
    }
    // إعادة إرسال دعوة معلّقة: تجدّد مهلتها وتُرسل بالبريد
    if ($action === 'resend' && !empty($_POST['invite_id'])) { // دعوة بريد لمن ليس له حساب: يُعاد إرسال الرابط نفسه
        $iq = $pdo->prepare('SELECT id, role, email, token FROM workspace_invites WHERE id = ? AND workspace_id = ? AND email IS NOT NULL AND expires_at > NOW()'); $iq->execute([(int)$_POST['invite_id'], $wid]); $ir = $iq->fetch();
        if (!$ir || $above($ir['role'])) { flash('error', t('مالكش صلاحية.')); redirect(url('team') . '#inv'); }
        $sent = team_mail((string)$ir['email'], t('دعوة للانضمام إلى %s', $w['name']), t('%s يدعوك للانضمام إلى فريق %s. أنشئ حسابًا بهذا البريد نفسه من الرابط.', $me['name'], $w['name']), invite_url((string)$ir['token']), t('قبول الدعوة'));
        log_activity('team.resend', (string)$ir['email']);
        flash($sent ? 'success' : 'error', $sent ? t('أُعيد إرسال الدعوة بالبريد.') : t('تعذر إرسال البريد. انسخ الرابط وأرسله بنفسك.'));
        redirect(url('team') . '#inv');
    }
    if ($action === 'resend') {
        $iq = $pdo->prepare("SELECT wu.role, u.email FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = ? AND wu.user_id = ? AND wu.status = 'pending'"); $iq->execute([$wid, $uid]); $ir = $iq->fetch();
        if (!$ir || $above($ir['role'])) { flash('error', t('مالكش صلاحية.')); redirect(url('team') . '#inv'); }
        $pdo->prepare("UPDATE workspace_users SET created_at = NOW() WHERE workspace_id = ? AND user_id = ? AND status = 'pending'")->execute([$wid, $uid]);
        $sent = team_mail((string)$ir['email'], t('دعوة للانضمام إلى %s', $w['name']), t('%s يدعوك للانضمام إلى فريق %s.', $me['name'], $w['name']), inv_link($wid, $uid, (string)$ir['email'], base_url()), t('عرض الدعوة'));
        log_activity('team.resend', (string)$ir['email']);
        flash('success', $sent ? t('جُدّدت الدعوة وأُرسلت بالبريد.') : t('تعذر إرسال البريد. انسخ الرابط وأرسله بنفسك.'));
        redirect(url('team') . '#inv');
    }
    // تمديد رابط دعوة أسبوعًا
    if ($action === 'extend') {
        $xid = (int)($_POST['invite_id'] ?? 0);
        $iq = $pdo->prepare('SELECT role, email FROM workspace_invites WHERE id = ? AND workspace_id = ? AND expires_at > NOW()'); $iq->execute([$xid, $wid]); $ix = $iq->fetch(); $ir = $ix ? $ix['role'] : false;
        if ($ir === false || $above($ir)) { flash('error', t('مالكش صلاحية.')); redirect(url('team') . '#inv'); }
        $xu = $pdo->prepare('UPDATE workspace_invites SET expires_at = expires_at + INTERVAL 7 DAY WHERE id = ? AND workspace_id = ? AND expires_at > NOW() AND expires_at < NOW() + INTERVAL 60 DAY'); $xu->execute([$xid, $wid]);
        if (!$xu->rowCount()) { flash('error', t('لا يمكن تمديد هذا الرابط أكثر: أقصى مدة 60 يومًا من الآن.')); redirect(url('team') . '#inv'); }
        log_activity('team.extend', '#' . $xid . ($ix['email'] ? ' ' . $ix['email'] : ''));
        flash('success', t('مُدّد الرابط 7 أيام.'));
        redirect(url('team') . '#inv');
    }

    // إنشاء أو تعديل دور مخصص
    if (in_array($action, ['role_save', 'role_delete', 'invite_link', 'acc_perm'], true) && $myRt) { flash('error', t('دورك الحالي مؤقت: لا يمكنك تعديل الأدوار أو حسابات الأعضاء أو إنشاء رابط دعوة عام، حتى لا يبقى أثر الصلاحية بعد انتهائها.')); redirect(url('team')); }
    $pickAccs = function (string $back = '') use (&$action): array { // نقبل فقط حسابات موجودة فعلًا في الشركة
        $mode = (string)($_POST['acc_mode'] ?? ''); if ($mode === 'all') return [];
        $ids = array_values(array_filter(array_map('strval', array_filter((array)($_POST['accs'] ?? []), 'is_scalar')), function ($x) { return preg_match('/^[\w-]{1,64}$/', $x); }));
        // «حسابات محددة» بلا أي حساب خطأ، لا سماح بالكل
        if (!$ids && ($mode === 'some' || in_array($action, ['acc_perm', 'bulk'], true))) { flash('error', t('اختر حسابًا واحدًا على الأقل، أو اختر «كل الحسابات».')); redirect(url('team') . $back); }
        if (!$ids) return [];
        $known = null; try { $zt = zernio_or_null(); if ($zt) $known = array_map('strval', array_column($zt->accounts(zernio_profile()), '_id')); } catch (Throwable $ex) {}
        if ($known === null) { flash('error', t('تعذر التحقق من الحسابات الآن، ولم يُحفظ شيء. حاول مرة أخرى.')); redirect(url('team') . $back); }
        $ids = array_values(array_intersect($ids, $known));
        if (!$ids) { flash('error', t('الحسابات المختارة لم تعد مربوطة. حدّث الصفحة واختر من جديد.')); redirect(url('team') . $back); }
        return $ids;
    };
    $setAccs = function (int $u, array $ids) use ($wid): bool {
        $old = []; setting_json_edit('acc_perm_' . $wid, function (array $m) use ($u, $ids, &$old) { $old = array_map('strval', (array)($m[$u] ?? [])); if ($ids) $m[$u] = $ids; else unset($m[$u]); return $m; });
        if (!array_diff($old, $ids) && !array_diff($ids, $old)) return false;
        if (function_exists('adr_recheck')) adr_recheck($u); // روابط تقارير الإعلانات تُفحص في أول تشغيل دوري
        log_activity('team.acc_perm', $u . ' ' . acc_perm_diff($old, $ids)); return true;
    };
    if ($action === 'bulk') { // تغيير الدور أو الحسابات لعدة أعضاء
        $op = in_str($_POST, 'op', 10); $us = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', in_str($_POST, 'uids', 2000)))))), 0, 100);
        if (!$us || !in_array($op, ['role', 'accs'], true)) { flash('error', t('اختر عضوًا واحدًا على الأقل.')); redirect(url('team')); }
        if ($op === 'role' && (!isset($_POST['role']) || !valid_role((string)$_POST['role']) || $_POST['role'] === 'owner')) { flash('error', t('اختر دورًا من القائمة. لا تُمنح الملكية لعدة أعضاء معًا.')); redirect(url('team')); }
        if ($op === 'role' && $above($role)) { flash('error', t('لا يمكنك منح دور فيه صلاحيات أكثر من صلاحياتك.')); redirect(url('team')); }
        if ($op === 'accs' && $myRt) { flash('error', t('دورك الحالي مؤقت: لا يمكنك تعديل الأدوار أو حسابات الأعضاء أو إنشاء رابط دعوة عام، حتى لا يبقى أثر الصلاحية بعد انتهائها.')); redirect(url('team')); }
        $ids = $op === 'accs' ? $pickAccs() : []; $done = $same = 0; $skip = [];
        foreach ($us as $u) {
            $pdo->beginTransaction(); $say = false;
            try {
                $q = $pdo->prepare("SELECT wu.role, u.name FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = ? AND wu.user_id = ? AND wu.status = 'active' FOR UPDATE"); $q->execute([$wid, $u]); $r = $q->fetch();
                $tr = rt_map($wid)[$u] ?? null; $why = '';
                if (!$r) $why = t('لم يعد عضوًا'); elseif ($u === (int)$me['id']) $why = t('حسابك أنت'); elseif ($r['role'] === 'owner') $why = t('مالك'); elseif ($above($r['role']) || ($tr && $above((string)$tr['role_back']))) $why = t('دوره أعلى من دورك');
                elseif ($op === 'accs' && in_array('team.manage', role_permissions((string)$r['role'], $wid), true)) $why = t('يدير الفريق، فيرى كل الحسابات');
                if ($why !== '') $skip[] = ($r ? $r['name'] : '#' . $u) . ' (' . $why . ')';
                elseif ($op === 'role' && $r['role'] === $role) $same++;
                elseif ($op === 'role') { $pdo->prepare('UPDATE workspace_users SET role = ? WHERE workspace_id = ? AND user_id = ?')->execute([$role, $wid, $u]); rt_clear($wid, $u); $say = true; }
                $pdo->commit();
                if ($why === '' && $op === 'accs') { if ($setAccs($u, $ids)) $done++; else $same++; }
                if ($say) { $done++; log_activity('team.role', $u . ' ' . $r['role'] . ' -> ' . $role); team_notify($u, ['غيّر %s دورك في الشركة إلى: %s', $me['name'], note_by(function () use ($role) { return role_label($role); })]); }
            } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log('team bulk: ' . $ex->getMessage()); $skip[] = '#' . $u . ' (' . t('تعذر الحفظ') . ')'; }
        }
        $m = $done ? ($op === 'role' ? t('تغيّر الدور إلى «%1$s»، وعدد الأعضاء: %2$s.', role_label($role), $done) : t('حُفظت الحسابات المسموحة، وعدد الأعضاء: %s.', $done)) : t('لم يتغير شيء.');
        if ($same) $m .= ' ' . t('كان كذلك من قبل: %s.', $same); if ($skip) $m .= ' ' . t('لم يشملهم التغيير: %s', implode(lang() === 'ar' ? '، ' : ', ', $skip));
        flash($done ? ($skip ? 'info' : 'success') : ($skip ? 'error' : 'info'), $m); redirect(url('team'));
    }
    if ($action === 'acc_perm') {
        $uid = (int)($_POST['user_id'] ?? 0);
        if ($uid === (int)$me['id']) { flash('error', t('لا يمكنك تعديل الحسابات المسموحة لنفسك.')); redirect(url('team')); }
        $tm = $pdo->prepare("SELECT role FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'active'"); $tm->execute([$wid, $uid]); $trole = $tm->fetchColumn();
        if ($trole === false || (!is_ws_owner() && ($trole === 'owner' || array_diff(role_permissions((string)$trole, $wid), role_permissions((string)ws('my_role'), $wid))))) { flash('error', t('مالكش صلاحية.')); redirect(url('team')); }
        $ids = $pickAccs();
        $setAccs($uid, $ids);
        flash('success', t('اتحفظت الحسابات المسموحة.'));
        redirect(url('team'));
    }
    if ($action === 'role_save') {
        $name = trim(mb_substr(trim((string)preg_replace('/\s+/u', ' ', mb_scrub(is_string($_POST['name'] ?? null) ? $_POST['name'] : ''))), 0, 80)); if (preg_replace('/[\p{Cf}\p{Cc}\p{Z}\s]+/u', '', $name) === '') $name = '';
        if (!ai_lock('team_roles', $wid, 8)) { flash('error', t('تعذر الحفظ، ولم يتغير شيء. حاول مرة أخرى.')); redirect(url('team') . '#roles'); } // طلبان معًا: دور واحد بالاسم
        $perms = array_filter((array)($_POST['perms'] ?? []), 'is_string'); if (($_POST['pv'] ?? '') !== '5') $perms = perms_norm(in_array($_POST['pv'] ?? '', ['2', '3', '4'], true) ? array_merge($perms, ['_v' . $_POST['pv']]) : $perms); /* نموذج فُتح قبل فصل الصلاحيات */ $perms = array_values(array_intersect($perms, all_permissions()));
        if (!is_ws_owner()) $perms = array_values(array_intersect($perms, role_permissions((string)ws('my_role'), $wid))); // مفيش ترقية لنفسك عن طريق دور جديد
        $rid = (int)($_POST['role_id'] ?? 0);
        $dq = $pdo->prepare('SELECT COUNT(*) FROM workspace_roles WHERE workspace_id = ? AND LOWER(name) = ? AND id <> ?'); $dq->execute([$wid, mb_strtolower($name), $rid]);
        if ($name === '') {
            flash('error', t('اكتب اسم الدور.'));
        } elseif (!$perms) {
            flash('error', t('اختر صلاحية واحدة على الأقل لهذا الدور.'));
        } elseif ((int)$dq->fetchColumn() || in_array(mb_strtolower($name), array_map('mb_strtolower', [t('صاحب الشركة'), 'صاحب الشركة', 'المالك', 'owner', 'company owner']), true)) {
            flash('error', t('يوجد دور بهذا الاسم. اختر اسمًا آخر.'));
        } elseif ($rid && !(function () use ($pdo, $rid, $wid, &$oldPerms) { $q = $pdo->prepare('SELECT permissions FROM workspace_roles WHERE id = ? AND workspace_id = ?'); $q->execute([$rid, $wid]); $v = $q->fetchColumn(); $oldPerms = $v === false ? null : perms_norm((string)$v); return $v !== false; })()) {
            flash('error', t('هذا الدور لم يعد موجودًا. حدّث الصفحة واختر دورًا آخر.'));
        } elseif ($rid) {
            if (!is_ws_owner()) { $rp = $pdo->prepare('SELECT permissions FROM workspace_roles WHERE id = ? AND workspace_id = ?'); $rp->execute([$rid, $wid]); if (array_diff(perms_norm((string)$rp->fetchColumn()), role_permissions((string)ws('my_role'), $wid))) { flash('error', t('هذا الدور فيه صلاحيات أعلى من صلاحياتك.')); redirect(url('team') . '#roles'); } }
            $pdo->prepare("UPDATE workspace_roles SET name = ?, permissions = ? WHERE id = ? AND workspace_id = ?")->execute([$name, json_encode(array_merge($perms, [PERM_MARK])), $rid, $wid]);
            $pAdd = array_diff($perms, (array)$oldPerms); $pDel = array_diff((array)$oldPerms, $perms);
            log_activity('team.role_update', $name . ($pAdd ? ' +' . implode(',', $pAdd) : '') . ($pDel ? ' -' . implode(',', $pDel) : ''));
            flash('success', t('اتحفظ الدور "%s".', $name));
        } else {
            $pdo->prepare("INSERT INTO workspace_roles (workspace_id, name, permissions) VALUES (?, ?, ?)")->execute([$wid, $name, json_encode(array_merge($perms, [PERM_MARK]))]);
            log_activity('team.role_create', $name);
            flash('success', t('اتعمل الدور "%s". تقدر تديه لأي عضو من القائمة.', $name));
        }
        redirect(url('team') . '#roles');
    }
    if ($action === 'role_delete') {
        $rid = (int)($_POST['role_id'] ?? 0);
        if (!is_ws_owner()) { $rp = $pdo->prepare('SELECT permissions FROM workspace_roles WHERE id = ? AND workspace_id = ?'); $rp->execute([$rid, $wid]); if (array_diff(perms_norm((string)$rp->fetchColumn()), role_permissions((string)ws('my_role'), $wid))) { flash('error', t('هذا الدور فيه صلاحيات أعلى من صلاحياتك.')); redirect(url('team') . '#roles'); } }
        // دور مستخدم لا يُحذف: لا دور بديل يُنقل إليه أصحابه
        $uq = $pdo->prepare("SELECT (SELECT COUNT(*) FROM workspace_users WHERE workspace_id = ? AND role = ?) + (SELECT COUNT(*) FROM workspace_invites WHERE workspace_id = ? AND role = ? AND expires_at > NOW())"); $uq->execute([$wid, 'r' . $rid, $wid, 'r' . $rid]); $inUse = (int)$uq->fetchColumn() + rt_back_count($wid, 'r' . $rid) + xl_role_count($wid, 'r' . $rid);
        if ($inUse) { flash('error', t('الدور مستخدم، فلا يُحذف. الأعضاء والدعوات عليه: %s. انقلهم إلى دور آخر أولًا.', $inUse)); redirect(url('team') . '#roles'); }
        $rn = $pdo->prepare('SELECT name FROM workspace_roles WHERE id = ? AND workspace_id = ?'); $rn->execute([$rid, $wid]); $rnm = $rn->fetchColumn();
        if ($rnm === false) { flash('error', t('هذا الدور لم يعد موجودًا. حدّث الصفحة واختر دورًا آخر.')); redirect(url('team') . '#roles'); }
        $pdo->prepare("DELETE FROM workspace_roles WHERE id = ? AND workspace_id = ?")->execute([$rid, $wid]);
        log_activity('team.role_delete', (string)$rnm);
        flash('success', t('حُذف الدور.'));
        redirect(url('team') . '#roles');
    }

    // نقل الملكية لعضو تاني (للمالك بس)
    if ($action === 'transfer') {
        $myNew = (string)($_POST['my_role'] ?? '');
        if (!valid_role($myNew) || $myNew === 'owner') { flash('error', t('اختر دورك بعد النقل. إن لم تجد أدوارًا فأنشئ دورًا من تبويب «الأدوار».')); redirect(url('team') . '#transfer'); }
        $st = $pdo->prepare("SELECT u.name, u.email, wu.role FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = ? AND wu.user_id = ? AND wu.status = 'active'");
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
        } elseif (too_many_attempts($pdo)) {
            flash('error', t('محاولات كثيرة بكلمة مرور خاطئة. حاول بعد 15 دقيقة.'));
        } elseif (!(function () use ($pdo, $me) { $q = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?'); $q->execute([$me['id']]); return password_verify((string)($_POST['current'] ?? ''), (string)$q->fetchColumn()); })()) {
            record_failed_attempt($pdo);
            flash('error', t('كلمة المرور غير صحيحة.'));
        } else {
            $pdo->beginTransaction();
            try {
                owners_lock_count($wid); // يحجز صفوف المالكين: طلبا نقل متزامنان لا ينتجان مالكَين
                $ow = $pdo->prepare("SELECT role FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'active' FOR UPDATE"); $ow->execute([$wid, (int)$me['id']]);
                if ($ow->fetchColumn() !== 'owner') throw new RuntimeException('not owner anymore');
                $tk = $pdo->prepare("SELECT role FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'active' FOR UPDATE"); $tk->execute([$wid, $uid]);
                if ($tk->fetchColumn() === false) throw new RuntimeException('target gone'); // أُزيل العضو في الأثناء: لا تبقَ الشركة بلا مالك
                $pdo->prepare("UPDATE workspace_users SET role = 'owner' WHERE workspace_id = ? AND user_id = ? AND status = 'active'")->execute([$wid, $uid]);
                $pdo->prepare("UPDATE workspace_users SET role = ? WHERE workspace_id = ? AND user_id = ?")->execute([$myNew, $wid, $me['id']]);
                rt_clear($wid, $uid);
                $pdo->commit();
            } catch (Throwable $ex) { $pdo->rollBack(); flash('error', t('تعذر نقل الملكية، ولم يتغير شيء. حاول مرة أخرى.')); redirect(url('team') . '#transfer'); }
            log_activity('team.transfer_ownership', $target['name'] . ' (' . $uid . ')');
            with_lang(team_lang($wid), function () use ($pdo, $wid, $uid, $me, $w, $target) {
                team_notify($uid, ['نقل %s ملكية الشركة إليك. أنت الآن مالكها.', $me['name']]);
                team_mail((string)$target['email'], t('أصبحت مالك %s', $w['name']), t('نقل %s ملكية شركة %s إليك. أنت الآن مالكها.', $me['name'], $w['name']), base_url() . '/' . url('team'), t('فتح المنصة'));
                team_mail((string)$me['email'], t('نُقلت ملكية %s', $w['name']), t('نُقلت ملكية شركة %s من حسابك إلى %s. إن لم تفعل ذلك بنفسك فغيّر كلمة مرورك وتواصل مع الدعم فورًا.', $w['name'], $target['name']), base_url() . '/' . url('account'), t('فتح المنصة'));
                $oq = $pdo->prepare("SELECT user_id FROM workspace_users WHERE workspace_id = ? AND role = 'owner' AND status = 'active' AND user_id NOT IN (?, ?)"); $oq->execute([$wid, $uid, (int)$me['id']]);
                foreach ($oq->fetchAll(PDO::FETCH_COLUMN) as $o) team_notify((int)$o, ['نقل %s ملكيته في الشركة إلى %s.', $me['name'], $target['name']]);
            });
            flash('success', t('الملكية اتنقلت لـ %s.', $target['name']));
            redirect(url(can_after_transfer($myNew) ? 'team' : 'dashboard'));
        }
        redirect(url('team') . '#transfer');
    }

    if ($action === 'invite_email') {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if ($role === 'owner') { flash('error', t('لا تُمنح الملكية بدعوة. ادعُه بدور آخر، ثم اجعله مالكًا بعد انضمامه.')); redirect(url('team') . '#inv'); }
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
                flash('error', t('له دعوة سابقة لم يردّ عليها. أعد إرسالها أو ألغها من تبويب «الدعوات».'));
            } else {
                $ids = $pickAccs('#inv');
                if (!$ids && empty($_POST['was_ok']) && !in_array('team.manage', role_permissions($role, $wid), true) && ($old = array_values(array_intersect(array_map('strval', (array)(acc_was($wid)[$existing] ?? [])), array_keys(acc_names()))))) {
                    $_SESSION['inv_was'] = ['email' => $email, 'role' => $role, 'ids' => $old, 'wid' => $wid]; redirect(url('team') . '#inv'); // كان مقيدًا قبل إزالته: يُسأل المدير قبل أن يرى كل الحسابات
                }
                acc_perm_put($wid, (int)$existing, $ids); // قبل الدعوة: لا يقبلها بلا قيدها
                $pdo->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status, invited_by) VALUES (?, ?, ?, 'pending', ?)")
                    ->execute([$wid, $existing, $role, $me['id']]);
                log_activity('team.invite', $email);
                $sent = team_mail($email, t('دعوة للانضمام إلى %s', $w['name']), t('%s يدعوك للانضمام إلى فريق %s.', $me['name'], $w['name']), inv_link($wid, (int)$existing, $email, base_url()), t('عرض الدعوة'));
                flash($sent ? 'success' : 'error', $sent ? t('أُرسلت الدعوة إلى %s. تجدها في تبويب «الدعوات».', $email) : t('أُنشئت الدعوة إلى %s، وتعذر إرسال البريد. تجدها في تبويب «الدعوات».', $email));
            }
        } else {
            $oq = $pdo->prepare('SELECT role FROM workspace_invites WHERE workspace_id = ? AND email = ?'); $oq->execute([$wid, $email]);
            foreach ($oq->fetchAll(PDO::FETCH_COLUMN) as $or) if ($above($or)) { flash('error', t('لهذا البريد دعوة بدور أعلى من دورك. اطلب من المالك تعديلها.')); redirect(url('team') . '#inv'); }
            $ids = $pickAccs('#inv'); $pdo->prepare("DELETE FROM workspace_invites WHERE workspace_id = ? AND email = ?")->execute([$wid, $email]);
            $token = make_invite($pdo, $wid, $email, $role, (int)$me['id'], 14, null, $ids);
            log_activity('team.invite', $email);
            $sent = team_mail($email, t('دعوة للانضمام إلى %s', $w['name']), t('%s يدعوك للانضمام إلى فريق %s. أنشئ حسابًا بهذا البريد نفسه من الرابط.', $me['name'], $w['name']), invite_url($token), t('قبول الدعوة'));
            flash($sent ? 'success' : 'error', $sent ? t('أُرسلت الدعوة إلى %s. تجدها في تبويب «الدعوات».', $email) : t('أُنشئت الدعوة إلى %s، وتعذر إرسال البريد. تجدها في تبويب «الدعوات».', $email));
        }
        redirect(url('team') . '#inv');
    }

    if ($action === 'invite_link') {
        $days = in_array((int)($_POST['days'] ?? 7), [1, 3, 7, 14, 30], true) ? (int)$_POST['days'] : 7;
        if (!role_public_ok($role, $wid)) { flash('error', t('لا يُعطى دور يدير الفريق أو إعدادات الشركة برابط عام. ادعُ الشخص ببريده.')); redirect(url('team') . '#inv'); }
        $max = in_array((int)($_POST['max'] ?? 10), [1, 5, 10, 25, 100], true) ? (int)$_POST['max'] : 10;
        $token = make_invite($pdo, $wid, null, $role, (int)$me['id'], $days, $max, $pickAccs('#inv'));
        $_SESSION['new_invite_link'] = ['url' => invite_url($token), 'for' => null];
        log_activity('team.invite_link', $role);
        redirect(url('team') . '#inv');
    }

    if ($action === 'revoke') {
        $iq = $pdo->prepare('SELECT role FROM workspace_invites WHERE id = ? AND workspace_id = ?'); $xid = (int)($_POST['invite_id'] ?? 0); $iq = $pdo->prepare('SELECT role, email FROM workspace_invites WHERE id = ? AND workspace_id = ?'); $iq->execute([$xid, $wid]); $ix = $iq->fetch(); $ir = $ix ? $ix['role'] : false; if ($above($ir)) { flash('error', t('مالكش صلاحية.')); redirect(url('team') . '#inv'); }
        if ($ir === false) { flash('error', t('هذه الدعوة لم تعد موجودة.')); redirect(url('team') . '#inv'); }
        $pdo->prepare("DELETE FROM workspace_invites WHERE id = ? AND workspace_id = ?")->execute([$xid, $wid]);
        log_activity('team.revoke', '#' . $xid . ($ix['email'] ? ' ' . $ix['email'] : ''));
        flash('success', t('اتلغت الدعوة.'));
        redirect(url('team') . '#inv');
    }

    if ($action === 'cancel_pending') {
        $iq = $pdo->prepare("SELECT wu.role, u.email FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = ? AND wu.user_id = ? AND wu.status = 'pending'"); $iq->execute([$wid, $uid]); $ix = $iq->fetch(); $ir = $ix ? $ix['role'] : false; if ($above($ir)) { flash('error', t('مالكش صلاحية.')); redirect(url('team') . '#inv'); }
        if ($ir === false) { flash('error', t('هذه الدعوة لم تعد موجودة.')); redirect(url('team') . '#inv'); }
        $pdo->prepare("DELETE FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'pending'")->execute([$wid, $uid]); acc_perm_put($wid, $uid, []);
        log_activity('team.cancel_invite', (string)$ix['email']);
        flash('success', t('اتلغت الدعوة.'));
        redirect(url('team') . '#inv');
    }

    if ($action === 'preview') {
        $uid = (int)($_POST['user_id'] ?? 0); $pq = $pdo->prepare("SELECT u.name, wu.role FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = ? AND wu.user_id = ? AND wu.status = 'active'"); $pq->execute([$wid, $uid]); $pm = $pq->fetch();
        if (!is_ws_owner() || !empty($w['__admin_enter']) || !empty($_SESSION['impersonator'])) flash('error', t('المعاينة كعضو متاحة لمالك الشركة فقط.'));
        elseif (!$pm || $pm['role'] === 'owner' || $uid === (int)$me['id']) flash('error', t('اختر عضوًا نشطًا ليس مالكًا.'));
        else { $_SESSION['pv'] = ['ws' => $wid, 'uid' => $uid, 'name' => (string)$pm['name'], 'at' => time()]; log_activity('team.preview', (string)$uid); redirect(url('dashboard')); }
        redirect(url('team'));
    }
    if ($action === 'role_temp' || $action === 'role_temp_end') {
        $uid = (int)($_POST['user_id'] ?? 0); $role = in_str($_POST, 'role', 20); $until = null; rt_table(); if ((string)setting('role_temp_used', '') === '') save_setting('role_temp_used', '1');
        $dv = in_str($_POST, 'until', 10); $tz = new DateTimeZone(site_timezone()); $dt = DateTime::createFromFormat('!Y-m-d', $dv, $tz);
        if ($dt && $dt->format('Y-m-d') === $dv) $until = (clone $dt)->setTime(23, 59, 59)->getTimestamp();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("SELECT role FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'active' FOR UPDATE"); $st->execute([$wid, $uid]); $cur = $st->fetchColumn();
            $tq = $pdo->prepare('SELECT * FROM role_temp WHERE workspace_id = ? AND user_id = ? FOR UPDATE'); $tq->execute([$wid, $uid]); $tr = $tq->fetch() ?: null; if ($tr && $tr['role_temp'] !== $cur) $tr = null; // تغيّر الدور يدويًا بعدها
            $above = function (string $r) use ($wid, $myPerms) { return !is_ws_owner() && array_diff(role_permissions($r, $wid), $myPerms); }; $er = null; $msg = ''; $say = null;
            if ($cur === false) $er = t('العضو ده مش موجود.');
            elseif ($uid === (int)$me['id']) $er = t('لا يمكنك تغيير دورك المؤقت بنفسك.');
            elseif ($cur === 'owner') $er = t('مالك الشركة لديه كل الصلاحيات، فلا يحتاج دورًا مؤقتًا.');
            elseif ($above((string)$cur) || ($tr && $above((string)$tr['role_back']))) $er = t('لا يمكنك تعديل أو إزالة عضو لديه صلاحيات أكثر منك.');
            elseif ($action === 'role_temp_end') {
                if (!$tr) $er = t('انتهى الدور المؤقت من قبل.');
                else { $pdo->prepare('UPDATE workspace_users SET role = ? WHERE workspace_id = ? AND user_id = ?')->execute([$tr['role_back'], $wid, $uid]); rt_clear($wid, $uid); $msg = t('انتهى الدور المؤقت، وعاد العضو إلى: %s', role_label((string)$tr['role_back'], $wid)); $say = ['انتهى دورك المؤقت، وعدت إلى دورك: %s', (string)$tr['role_back']]; log_activity('team.role_temp_end', $uid . ' ' . $cur . ' -> ' . $tr['role_back']); }
            } else {
                $back = $tr ? (string)$tr['role_back'] : (string)$cur;
                if ($role === 'owner' || !valid_role($role, $wid)) $er = t('اختر دورًا من القائمة. لا تُعطى الملكية مؤقتًا.');
                elseif ($above($role)) $er = t('لا يمكنك منح دور فيه صلاحيات أكثر من صلاحياتك.');
                elseif ($role === $back) $er = t('هذا هو دوره الأصلي. اختر دورًا آخر.');
                elseif ($until === null || $until < time() || $until > time() + 366 * 86400) $er = t('اختر تاريخ انتهاء من اليوم إلى سنة.');
                else {
                    $pdo->prepare('UPDATE workspace_users SET role = ? WHERE workspace_id = ? AND user_id = ?')->execute([$role, $wid, $uid]);
                    $pdo->prepare('REPLACE INTO role_temp (workspace_id, user_id, role_back, role_temp, until_at, by_uid) VALUES (?,?,?,?,?,?)')->execute([$wid, $uid, $back, $role, gmdate('Y-m-d H:i:s', $until), (int)$me['id']]);
                    $msg = t('أُعطي الدور المؤقت حتى نهاية يوم %s، ثم يعود إلى: %s', $dt->format('d/m/Y'), role_label($back, $wid)); $say = ['حصلت على دور مؤقت في الشركة: %s', $role]; log_activity('team.role_temp', $uid . ' ' . $cur . ' -> ' . $role);
                }
            }
            $pdo->commit(); flash($er ? 'error' : 'success', $er ?: $msg); if (!$er && $say) rt_notify($wid, $uid, $say);
        } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log('role_temp: ' . $ex->getMessage()); flash('error', t('تعذر الحفظ، ولم يتغير شيء. حاول مرة أخرى.')); }
        redirect(url('team'));
    }
    if ($action === 'role' || $action === 'remove') {
        $pdo->beginTransaction(); $ownN = owners_lock_count($wid); // الفحص والتعديل في معاملة واحدة
        try {
        $after = function () {};
        $st = $pdo->prepare("SELECT role FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'active' FOR UPDATE");
        $st->execute([$wid, $uid]);
        $current = $st->fetchColumn();
        $myTemp = $uid === (int)$me['id'] && isset(rt_map($wid)[$uid]);
        $losingOwner = $current === 'owner' && ($action === 'remove' || $role !== 'owner');
        if ($current === 'owner' && !is_ws_owner()) {
            flash('error', t('مالك الشركة بس يقدر يغيّر دور مالك تاني أو يشيله.'));
        } elseif ($current === false) {
            flash('error', t('العضو ده مش موجود.'));
        } elseif ($losingOwner && $ownN <= 1) {
            flash('error', t('لازم يفضل صاحب شركة واحد على الأقل.'));
        } elseif (!is_ws_owner() && $current !== false && array_diff(role_permissions((string)$current, $wid), $myPerms)) {
            flash('error', t('لا يمكنك تعديل أو إزالة عضو لديه صلاحيات أكثر منك.'));
        } elseif ($action === 'role' && !is_ws_owner() && array_diff(role_permissions($role, $wid), $myPerms)) {
            flash('error', t('لا يمكنك منح دور فيه صلاحيات أكثر من صلاحياتك.'));
        } elseif ($action === 'role' && $myTemp) {
            flash('error', t('دورك الحالي مؤقت، فلا تستطيع تغييره بنفسك.'));
        } elseif ($action === 'role' && $role === $current) {
            flash('info', t('هذا هو دوره الحالي، فلم يتغير شيء.'));
        } elseif ($action === 'role' && $role === 'owner' && too_many_attempts($pdo)) {
            flash('error', t('محاولات كثيرة بكلمة مرور خاطئة. حاول بعد 15 دقيقة.'));
        } elseif ($action === 'role' && $role === 'owner' && !$pwOk()) {
            if (empty($_SESSION['impersonator'])) record_failed_attempt($pdo);
            flash('error', !empty($_SESSION['impersonator']) ? t('هذا الإجراء غير متاح أثناء الدخول بحساب مستخدم آخر.') : t('كلمة المرور غير صحيحة.'));
        } elseif ($action === 'role') {
            $pdo->prepare("UPDATE workspace_users SET role = ? WHERE workspace_id = ? AND user_id = ?")->execute([$role, $wid, $uid]);
            rt_clear($wid, $uid); // التغيير اليدوي يلغي المؤقت
            log_activity('team.role', $uid . ' ' . $current . ' -> ' . $role);
            $after = function () use ($wid, $uid, $me, $role) {
                if ($uid !== (int)$me['id']) team_notify($uid, ['غيّر %s دورك في الشركة إلى: %s', $me['name'], note_by(function () use ($role) { return role_label($role); })]);
                flash('success', t('اتغيرت الصلاحية.'));
            };
        } else {
            $eq = $pdo->prepare('SELECT email FROM users WHERE id = ?'); $eq->execute([$uid]); $rmEmail = (string)$eq->fetchColumn();
            $pdo->prepare("DELETE FROM workspace_users WHERE workspace_id = ? AND user_id = ?")->execute([$wid, $uid]);
            $pdo->prepare('DELETE FROM workspace_invites WHERE workspace_id = ? AND created_by = ?')->execute([$wid, $uid]); // دعواته وروابطه لا تبقى صالحة بعده
            if (function_exists('mcp_tokens_delete_user')) mcp_tokens_delete_user($wid, $uid); // ولا رموز ربطه، حتى لو أُضيف من جديد
            rt_clear($wid, $uid);
            $after = function () use ($wid, $uid, $me, $w, $rmEmail) {
            setting_json_edit('ws_removed_' . $wid, function (array $rm) use ($uid) { $rm[(string)$uid] = 1; return $rm; }); // رابط دعوة قديم لا يعيده
            $old = []; setting_json_edit('acc_perm_' . $wid, function (array $m) use ($uid, &$old) { $old = (array)($m[$uid] ?? []); unset($m[$uid]); return $m; });
            if ($old || isset(acc_was($wid)[$uid])) setting_json_edit('acc_was_' . $wid, function (array $m) use ($uid, $old) { unset($m[$uid]); if ($old) $m[$uid] = array_values($old); return array_slice($m, -200, null, true); });
            log_activity('team.remove', $rmEmail);
            if ($uid !== (int)$me['id']) with_lang(team_lang($wid), function () use ($rmEmail, $me, $w) { team_mail($rmEmail, t('أُزيلت عضويتك من %s', $w['name']), t('أزال %s عضويتك من شركة %s. إن كان ذلك خطأ فتواصل معه.', $me['name'], $w['name']), base_url() . '/' . url('workspaces'), t('فتح المنصة')); });
            flash('success', t('اتشال من الشركة.'));
            };
        }
        $pdo->commit();
        } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); flash('error', t('تعذر الحفظ، ولم يتغير شيء. حاول مرة أخرى.')); redirect(url('team')); }
        $after(); // البريد والإشعارات بعد تثبيت التغيير
        if ($uid === (int)$me['id'] && $action === 'role') user_workspaces(true); // دوري قد تغيّر: اقرأه من جديد قبل اختيار الوجهة
        redirect(url($uid !== (int)$me['id'] ? 'team' : ($action === 'remove' ? 'workspaces' : (can('team.manage') ? 'team' : 'dashboard'))));
    }
}

$st = $pdo->prepare("SELECT u.id, u.name, u.email, u.last_login_at, wu.role, wu.status, wu.created_at AS joined_at FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = ? ORDER BY wu.status, u.name");
$st->execute([$wid]);
$members = $st->fetchAll();
$st = $pdo->prepare("SELECT * FROM workspace_invites WHERE workspace_id = ? AND expires_at > NOW() ORDER BY created_at DESC");
$st->execute([$wid]);
$links = $st->fetchAll();
if (mt_rand(1, 20) === 1) $pdo->prepare("DELETE FROM workspace_invites WHERE workspace_id = ? AND expires_at < NOW() - INTERVAL 1 DAY")->execute([$wid]); // تنظيف دوري لا مع كل فتح
$tlog = []; if (can('team.manage')) { try { $lq = $pdo->prepare("SELECT a.action, a.details, a.created_at, u.name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id WHERE a.workspace_id = ? AND (a.action LIKE 'team.%' OR a.action LIKE 'invite.%') ORDER BY a.id DESC LIMIT 25"); $lq->execute([$wid]); $tlog = $lq->fetchAll(); } catch (Throwable $ex) {} }
$act = [];
try {
    $st = $pdo->prepare("SELECT user_id, MAX(created_at) last_at, SUM(created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)) n7 FROM activity_log WHERE workspace_id = ? AND user_id IS NOT NULL AND created_at > NOW() - INTERVAL 90 DAY GROUP BY user_id");
    $st->execute([$wid]);
    foreach ($st->fetchAll() as $r) $act[(int)$r['user_id']] = $r;
} catch (Throwable $ex) { $act = []; }

$zAccs = []; $zErr = false; if (can('team.manage')) { try { $zt = zernio_or_null(); if ($zt) $zAccs = $zt->accounts(zernio_profile()); } catch (Throwable $e) { $zErr = true; } }
render(t('فريق %s', $w['name']), 'team', function () use ($members, $links, $me, $newLink, $w, $act, $zAccs, $zErr, $tlog) {
    $myPermsV = array_filter(all_permissions(), 'can'); $myRtV = is_ws_owner() ? null : (rt_map((int)$w['id'])[(int)$me['id']] ?? null); if ($myRtV) $myPermsV = array_intersect($myPermsV, role_permissions((string)$myRtV['role_back']));
    $select = function (bool $noOwner = false, bool $pub = false) use ($myPermsV) { // المالك لا يُدعى، والرابط العام لا يحمل دورًا إداريًّا
        $h = '<select name="role" class="input" required aria-label="' . e(t('الدور')) . '"><option value="" selected disabled>' . e(t('اختر الدور')) . '</option>';
        foreach (role_options() as $k => $l) {
            if ($k === 'owner' && ($noOwner || $pub || !is_ws_owner())) continue;
            // ما لا يُمنح هنا يظهر معطّلًا ومعه السبب، فلا يبدو ناقصًا من القائمة
            $why = !is_ws_owner() && array_diff(role_permissions((string)$k), $myPermsV) ? t('أعلى من صلاحياتك') : ($pub && !role_public_ok((string)$k, (int)ws('id')) ? t('بالبريد فقط') : '');
            if ($why !== '') { $h .= '<option disabled>' . e($l . ' (' . $why . ')') . '</option>'; continue; }
            $h .= '<option value="' . e($k) . '">' . e($l) . '</option>';
        }
        if (substr_count($h, '<option value="') === 2 && !strpos($h, 'value="owner"')) $h = str_replace(['<option value="r', ' selected disabled>'], ['<option selected value="r', ' disabled>'], $h); // دور واحد متاح: يُختار تلقائيًّا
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
        <p class="text-xs text-ink-600 mt-2"><?= e(t('يبقى هذا الرابط محفوظًا في تبويب «الدعوات» إلى أن ينتهي أو تلغيه.')) ?></p>
      </div>
    <?php endif; ?>

    <?php
    $invWas = $_SESSION['inv_was'] ?? null; unset($_SESSION['inv_was']); if ($invWas && (int)$invWas['wid'] === (int)$w['id']): $wn = array_intersect_key(acc_names(), array_flip($invWas['ids'])); ?>
      <div class="card p-5 mb-6 border-amber-200" role="alert"><b class="text-ink-900"><?= e(t('كان هذا العضو في الشركة، وحساباته محددة')) ?></b>
        <p class="text-sm text-ink-700 mt-1"><bdi dir="ltr"><?= e($invWas['email']) ?></bdi> · <?= e(t('الحسابات التي كان يعمل عليها: %s', implode(is_rtl() ? '، ' : ', ', $wn))) ?></p><p class="text-sm text-ink-600 mt-1"><?= e(t('لم تُرسل الدعوة بعد. اختر ما يراه عند عودته.')) ?></p>
        <div class="flex flex-wrap gap-2 mt-3"><?php foreach ([1, 0] as $lim): ?><form method="post" data-no-ajax><?= csrf_field() ?><input type="hidden" name="action" value="invite_email"><input type="hidden" name="was_ok" value="1"><input type="hidden" name="email" value="<?= e($invWas['email']) ?>"><input type="hidden" name="role" value="<?= e($invWas['role']) ?>"><input type="hidden" name="acc_mode" value="<?= $lim ? 'some' : 'all' ?>"><?php if ($lim) foreach ($invWas['ids'] as $i): ?><input type="hidden" name="accs[]" value="<?= e($i) ?>"><?php endforeach; ?><button class="<?= $lim ? 'btn-primary' : 'btn-ghost' ?>"><?= e($lim ? t('ادعُه بالحسابات نفسها') : t('ادعُه بكل الحسابات')) ?></button></form><?php endforeach; ?></div></div>
    <?php endif;
    $activeN = count(array_filter($members, function ($m) { return $m['status'] === 'active'; }));
    $pend = array_values(array_filter($members, function ($m) { return $m['status'] !== 'active'; }));
    $mailInv = count(array_filter($links, function ($l) { return (bool)$l['email']; }));
    $pubN = count($links) - $mailInv; $pendN = count(array_filter($pend, function ($m) { return strtotime((string)$m['joined_at']) > time() - 30 * 86400; })) + $mailInv;
    $noRole = !workspace_roles() ? t('لا توجد أدوار في شركتك بعد. أنشئ دورًا من تبويب «الأدوار»، ثم ادعُ الأعضاء به.') : t('لا يوجد دور تستطيع منحه: كل الأدوار تتضمن صلاحيات ليست في دورك الأصلي. اطلب الدعوة من صاحب الشركة.');
    $aboveV = function (string $r) use ($myPermsV) { return !is_ws_owner() && ($r === 'owner' || array_diff(role_permissions($r), $myPermsV)); };
    $live7 = count(array_filter($members, function ($m) use ($act) { return !empty($act[(int)$m['id']]['n7']); }));
    $plu = function (int $n, array $f) { // [مفرد، مثنى، جمع قلة، جمع كثرة، en one، en many]
        if (lang() !== 'ar') return $n . ' ' . ($n === 1 ? $f[4] : $f[5]);
        return $n === 1 ? $f[0] : ($n === 2 ? $f[1] : ($n <= 10 ? $n . ' ' . $f[2] : $n . ' ' . $f[3]));
    };
    $ago = function (?string $at) use ($plu) {
        if (!$at) return t('لا عمليات في آخر 90 يومًا');
        $m = max(0, (int)round((time() - strtotime($at)) / 60));
        if ($m < 60) return t('آخر عملية: قبل %s', $plu(max(1, $m), ['دقيقة', 'دقيقتين', 'دقائق', 'دقيقة', 'minute', 'minutes']));
        if ($m < 1440) return t('آخر عملية: قبل %s', $plu((int)round($m / 60), ['ساعة', 'ساعتين', 'ساعات', 'ساعة', 'hour', 'hours']));
        return t('آخر عملية: قبل %s', $plu((int)round($m / 1440), ['يوم', 'يومين', 'أيام', 'يومًا', 'day', 'days']));
    };
    ?>
    <div class="tmx-hero"><div><p><?= e(t('أدر أعضاء فريقك وأدوارهم وصلاحياتهم ودعواتهم من مكان واحد.')) ?></p></div>
      <?php pa_start(); ?><button type="button" class="btn-primary" data-tmx-inv><?= ui_icon('plus', 'w-4 h-4') ?><?= e(t('دعوة عضو')) ?></button><?php pa_end(); ?></div>
    <div class="ui-kpis">
      <?php $invT = implode(is_rtl() ? '، ' : ', ', array_filter([$pendN ? t('بالبريد: %s', $pendN) : '', $pubN ? t('روابط عامة: %s', $pubN) : ''])); foreach ([[t('أعضاء'), $activeN, ''], [t('نشطون آخر 7 أيام'), $live7 . ' / ' . $activeN, ''], [t('دعوات مفتوحة') . ($invT !== '' ? ' (' . $invT . ')' : ''), $pubN + $pendN, $pubN + $pendN ? 'text-amber-700' : '']] as [$l, $v, $c]): ?>
        <div class="ui-kpi ui-st"><b class="<?= $c ?>"><bdi dir="ltr"><?= e((string)$v) ?></bdi></b><span><?= e($l) ?></span></div>
      <?php endforeach; ?>
    </div>

    <div class="tmx-tabwrap"><nav class="tmx-tabs" id="tmx-tabs" role="tablist" aria-label="<?= e(t('أقسام صفحة الفريق')) ?>">
      <button type="button" class="on" data-t="mem" role="tab" aria-selected="true"><?= e(t('الأعضاء')) ?><em><?= $activeN ?></em></button>
      <button type="button" data-t="roles" role="tab" aria-selected="false"><?= e(t('الأدوار والصلاحيات')) ?></button>
      <button type="button" data-t="inv" role="tab" aria-selected="false"><?= e(t('الدعوات')) ?><em><?= $pubN + $pendN ?></em></button>
      <?php if (can('team.manage')): ?><button type="button" data-t="sec" role="tab" aria-selected="false"><?= e(t('الأمان')) ?></button><?php endif; ?>
      <?php if (is_ws_owner()): ?><button type="button" data-t="own" role="tab" aria-selected="false"><?= e(t('الملكية')) ?></button><?php endif; ?>
    </nav></div>
    <div>
      <div class="space-y-6">
        <div class="card overflow-hidden" data-tp="mem">
          <div class="px-5 py-4 border-b border-ink-100 flex flex-wrap items-center gap-2">
            <b class="text-ink-900 me-auto"><?= e(t('الأعضاء')) ?></b>
            <select id="tm-role" class="input !mt-0 !py-1.5 !w-auto text-sm" aria-label="<?= e(t('تصفية بالدور')) ?>"><option value=""><?= e(t('كل الأدوار')) ?></option><?php foreach (role_options() as $rk => $rl): ?><option value="<?= e($rk) ?>"><?= e($rl) ?></option><?php endforeach; ?></select>
            <select id="tm-sort" class="input !mt-0 !py-1.5 !w-auto text-sm" aria-label="<?= e(t('ترتيب الأعضاء')) ?>"><option value="name"><?= e(t('الترتيب: الاسم')) ?></option><option value="last"><?= e(t('الترتيب: آخر عملية')) ?></option><option value="role"><?= e(t('الترتيب: الدور')) ?></option></select>
            <input type="search" id="tm-q" aria-label="<?= e(t('بحث في الأعضاء')) ?>" class="input !mt-0 !py-1.5 text-sm w-full sm:w-56" placeholder="<?= e(t('ابحث بالاسم أو البريد…')) ?>">
          </div>
          <?php $bulkN = count(array_filter($members, function ($m) use ($me, $aboveV) { return $m['status'] === 'active' && (int)$m['id'] !== (int)$me['id'] && $m['role'] !== 'owner' && !$aboveV((string)$m['role']); }));
          if ($bulkN > 1): ?><div class="tm-bulk px-5 py-2 border-b border-ink-100 flex flex-wrap items-center gap-2 text-sm" id="tm-bulk"><label class="tm-ck"><input type="checkbox" id="tm-all"> <span><?= e(t('تحديد الكل')) ?></span></label><span id="tm-bn" class="text-ink-600" aria-live="polite"></span>
            <span class="flex flex-wrap gap-2 ms-auto" id="tm-bact" hidden><form method="post" data-no-ajax id="tm-brf"><?= csrf_field() ?><input type="hidden" name="action" value="bulk"><input type="hidden" name="op" value="role"><input type="hidden" name="uids"><select name="role" class="input !mt-0 !py-1.5 text-sm" aria-label="<?= e(t('الدور الجديد للمحددين')) ?>"><option value=""><?= e(t('تغيير الدور إلى…')) ?></option><?php foreach (role_options() as $rk => $rl): if ($rk === 'owner' || $aboveV((string)$rk)) continue; ?><option value="<?= e($rk) ?>"><?= e($rl) ?></option><?php endforeach; ?></select></form>
            <?php if ($zAccs && !(is_ws_owner() ? null : (rt_map((int)$w['id'])[(int)$me['id']] ?? null))): ?><button type="button" class="btn-ghost !py-1.5 text-sm" data-acc=""><?= e(t('الحسابات المسموحة')) ?></button><?php endif; ?></span></div><?php endif; ?>
          <?php $apAll = acc_perm_map(); $rtm = rt_map((int)$w['id']); $canPv = is_ws_owner() && empty($w['__admin_enter']) && empty($_SESSION['impersonator']); foreach ($members as $m): if ($m['status'] !== 'active') continue; $self = (int)$m['id'] === (int)$me['id']; $a = $act[(int)$m['id']] ?? null; ?>
            <div class="tm-row px-5 py-4 border-b last:border-0 border-ink-100 flex flex-wrap items-center gap-3" data-q="<?= e(mb_strtolower($m['name'] . ' ' . $m['email'])) ?>" data-role="<?= e($m['role']) ?>" data-name="<?= e(mb_strtolower($m['name'])) ?>" data-last="<?= $a ? (int)strtotime((string)$a['last_at']) : 0 ?>" data-rl="<?= e(role_label($m['role'])) ?>">
              <?php $canB = !$self && $m['role'] !== 'owner' && !$aboveV((string)$m['role']) && !(($rt0 = $rtm[(int)$m['id']] ?? null) && $aboveV((string)$rt0['role_back'])); if ($bulkN > 1): ?><label class="tm-ck"><input type="checkbox" data-pick="<?= (int)$m['id'] ?>" data-n="<?= e($m['name']) ?>" aria-label="<?= e(t('تحديد %s', $m['name'])) ?>"<?= $canB ? '' : ' disabled title="' . e($self ? t('حسابك أنت') : ($m['role'] === 'owner' ? t('مالك') : t('دوره أعلى من دورك'))) . '"' ?>></label><?php endif; ?>
              <span class="relative"><?= avatar(null, $m['name']) ?><?php if ($a && strtotime((string)$a['last_at']) > time() - 900): ?><span class="absolute -bottom-0.5 -end-0.5 w-3 h-3 rounded-full bg-lime-500 ring-2 ring-white" title="<?= e(t('نفّذ عملية خلال آخر 15 دقيقة')) ?>"></span><?php endif; ?></span>
              <div class="flex-1 min-w-[150px]">
                <div class="font-semibold text-ink-900"><?= e($m['name']) ?> <?= $self ? '<span class="text-xs text-ink-400">' . e(t('(أنت)')) . '</span>' : '' ?>
                  <?php if ($m['role'] === 'owner'): ?><span class="ms-1 rounded-full bg-amber-50 text-amber-700 text-[11px] px-2 py-0.5"><?= e(t('المالك')) ?></span><?php endif; ?></div>
                <div class="text-xs text-ink-500"><bdi dir="ltr"><?= e($m['email']) ?></bdi></div>
                <div class="text-xs text-ink-500"><?php $pAll = count(role_permissions('owner', (int)$w['id'])); $pN = $m['role'] === 'owner' ? $pAll : count(array_intersect(role_permissions((string)$m['role'], (int)$w['id']), role_permissions('owner', (int)$w['id']))); if ($pN >= $pAll) echo e(t('كل الصلاحيات')); else { $rps = role_permissions((string)$m['role'], (int)$w['id']); ?><details class="tm-pd"><summary class="cursor-pointer"><?= e(t('%s من %s صلاحية', $pN, $pAll)) ?></summary><ul class="mt-1 space-y-0.5"><?php foreach (permission_catalog() as $gn => $gp): if (!($gh = array_intersect_key($gp, array_flip($rps)))) continue; ?><li><b class="font-medium text-ink-700"><?= e($gn) ?>:</b> <?= e(implode(is_rtl() ? '، ' : ', ', $gh)) ?></li><?php endforeach; ?></ul></details><?php } ?></div>
                <?php if ($rt = $rtm[(int)$m['id']] ?? null): ?><div class="text-xs text-amber-700"><?= e(t('دور مؤقت حتى %s، ثم يعود إلى: %s', fmt_date($rt['until_at'] . 'Z', 'd/m/Y'), role_label((string)$rt['role_back'], (int)$w['id']))) ?></div><?php endif; ?>
                <div class="text-[11px] text-ink-500 mt-0.5"><?= e($ago($a['last_at'] ?? null)) ?><?php if (!empty($a['n7'])): ?> · <?= e(t('%s في 7 أيام', $plu((int)$a['n7'], ['عملية واحدة', 'عمليتان', 'عمليات', 'عملية', 'action', 'actions']))) ?><?php endif; ?> · <?= e(!empty($m['last_login_at']) ? t('آخر دخول: %s', fmt_date($m['last_login_at'] . ' UTC', 'd/m/Y')) : t('لم يسجّل الدخول بعد')) ?></div>
              </div>
                <form method="post" class="flex gap-1"><?= csrf_field() ?><input type="hidden" name="action" value="role"><input type="hidden" name="user_id" value="<?= (int)$m['id'] ?>">
                  <select name="role" data-rsel data-prev="<?= e($m['role']) ?>" data-n="<?= e($m['name']) ?>" data-self="<?= $self ? 1 : 0 ?>" aria-label="<?= e(t('دور %s', $m['name'])) ?>" class="input !mt-0 !py-1.5 text-sm" <?= $aboveV((string)$m['role']) ? 'disabled title="' . e(t('دور هذا العضو أعلى من دورك، فلا تستطيع تعديله.')) . '"' : '' ?>>
                    <?php if (!valid_role((string)$m['role'])): ?><option value="" selected disabled><?= e(t('دور محذوف')) ?></option><?php endif; ?>
                    <?php foreach (role_options() as $rk => $rl): if ($m['role'] !== $rk && $aboveV((string)$rk)) continue; ?>
                      <option value="<?= e($rk) ?>" <?= $m['role'] === $rk ? 'selected' : '' ?>><?= e($rl) ?></option>
                    <?php endforeach; ?>
                  </select></form>
                <?php if (!$self && $m['role'] !== 'owner' && $zAccs && !$aboveV((string)$m['role']) && !in_array('team.manage', role_permissions((string)$m['role']), true)): $ap = $apAll[(int)$m['id']] ?? []; // من يدير الفريق لا يُقيَّد بحسابات (acc_allowed) ?>
                <button type="button" class="text-sm rounded-lg px-3 py-1.5 border border-ink-200 hover:bg-ink-50" data-acc="<?= (int)$m['id'] ?>" data-n="<?= e($m['name']) ?>" data-ids="<?= e(implode(',', $ap)) ?>" aria-haspopup="dialog" aria-label="<?= e(t('الحسابات المسموحة لـ %s', $m['name'])) ?>"><?= $ap ? e($plu(count($ap), ['حساب واحد', 'حسابان', 'حسابات', 'حسابًا', 'account', 'accounts'])) : e(t('كل الحسابات')) ?></button>
                <?php endif; ?>
                <?php if (!$self && $m['role'] !== 'owner' && can('team.manage') && !$aboveV((string)$m['role']) && !($rt && $aboveV((string)$rt['role_back']))): ?><button type="button" class="text-sm rounded-lg px-3 py-1.5 border border-ink-200 hover:bg-ink-50" data-rt="<?= (int)$m['id'] ?>" data-n="<?= e($m['name']) ?>" data-b="<?= e($rt ? $rt['role_back'] : $m['role']) ?>" data-c="<?= e($rt ? $rt['role_temp'] : '') ?>" data-u="<?= e($rt ? fmt_date($rt['until_at'] . 'Z', 'Y-m-d') : '') ?>"><?= e(t('دور مؤقت')) ?></button><?php endif; ?>
                <?php if ($canPv && !$self && $m['role'] !== 'owner'): ?><form method="post" data-no-ajax><?= csrf_field() ?><input type="hidden" name="action" value="preview"><input type="hidden" name="user_id" value="<?= (int)$m['id'] ?>"><button class="text-sm rounded-lg px-3 py-1.5 border border-ink-200 hover:bg-ink-50" aria-label="<?= e(t('معاينة كما يرى %s', $m['name'])) ?>"><?= e(t('معاينة')) ?></button></form><?php endif; ?>
                <?php if (!$self && !$aboveV((string)$m['role'])): ?>
                <form method="post" data-confirm="<?= e(t('تشيل %s من الشركة؟', $m['name'])) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="user_id" value="<?= (int)$m['id'] ?>">
                  <button class="text-sm text-red-600 rounded-lg px-3 py-1.5 hover:bg-red-50"><?= e(t('إزالة')) ?></button></form>
                <?php endif; ?>
            </div>
          <?php endforeach; ?>
          <p id="tm-none" class="p-6 text-center text-sm text-ink-500" style="display:none"><?= e(t('لا يوجد أعضاء مطابقون.')) ?> <button type="button" class="link" id="tm-clear"><?= e(t('امسح البحث والتصفية')) ?></button></p>
          <p class="p-3 text-center border-t border-ink-100" id="tm-more-w" hidden><button type="button" class="btn-ghost !py-1.5 text-sm" id="tm-more"><?= e(t('عرض المزيد')) ?></button></p>
        </div>

        <?php if (can('team.manage')): $actM = array_values(array_filter($members, function ($m) { return $m['status'] === 'active'; })); ?>
        <div class="card overflow-hidden" id="tm-br" data-tp="sec" hidden>
          <div class="px-5 py-4 border-b border-ink-100 flex flex-wrap items-center gap-2">
            <div class="me-auto"><b class="text-ink-900"><?= e(t('فحص تسريبات البريد')) ?></b><p class="text-xs text-ink-500 mt-0.5"><?= e(t('نتحقق هل ظهر بريد أي عضو في تسريبات بيانات معروفة. الفحص مجاني عبر XposedOrNot، ولا نرسل أي كلمات مرور.')) ?></p></div>
            <button type="button" class="btn-ghost !py-1.5 text-sm" id="tm-br-stop" hidden><?= e(t('إيقاف')) ?></button><button type="button" class="btn-primary !py-1.5 text-sm" id="tm-br-go"><?= e(t('افحص الفريق')) ?></button>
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
          var T = <?= json_encode(['csrf' => csrf_token(), 'url' => url('team'), 'wait' => t('جارٍ الفحص…'), 'clean' => t('✓ لم يظهر في أي تسريب'), 'hit' => mb_substr(t('⚠ ظهر في تسريبات عددها: %s'), 2), 'err' => t('تعذر الفحص'), 'ask' => t('سيُرسل بريد كل عضو (العنوان فقط، بلا كلمات مرور) إلى خدمة XposedOrNot الخارجية للفحص. هل تتابع؟'), 'askOk' => t('افحص'), 'stopped' => t('أُوقف')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
          var stopB = document.getElementById('tm-br-stop'), halt = false;
          stopB.onclick = function () { halt = true; };
          go.onclick = function () { (window.fxAsk ? window.fxAsk(T.ask, { ok: T.askOk }) : Promise.resolve(true)).then(function (y) { if (!y) return;
            var rows = [].slice.call(document.querySelectorAll('#tm-br [data-br]')), i = 0; go.disabled = true; halt = false; stopB.hidden = false;
            (function next() {
              if (i >= rows.length || halt) { go.disabled = false; stopB.hidden = true; return; }
              var r = rows[i++], st = r.querySelector('[data-st]'), li = r.querySelector('[data-list]'); st.textContent = T.wait; st.style.color = '';
              var fd = new FormData(); fd.append('_csrf', T.csrf); fd.append('action', 'breach'); fd.append('uid', r.dataset.br);
              fetch(T.url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (x) { return x.json(); }).then(function (j) {
                if (!j.ok) { st.textContent = j.error || T.err; st.style.color = '#b45309'; }
                else if (!j.breaches.length) { st.textContent = T.clean; st.style.color = '#147A4D'; li.classList.add('hidden'); }
                else { st.textContent = T.hit.replace('%s', j.breaches.length); st.style.color = '#dc2626'; li.textContent = j.breaches.join(' · '); li.classList.remove('hidden'); }
              }).catch(function () { st.textContent = T.err; }).then(function () { setTimeout(next, 1100); });
            })();
          }); };
        })();
        </script>
        <?php if (is_ws_owner()): $sup = po_support_log((int)$w['id']); ?><div class="card overflow-hidden mb-4" data-tp="sec" hidden>
          <div class="px-5 py-4 border-b border-ink-100"><b class="text-ink-900"><?= e(t('دخول دعم المنصة إلى شركتك')) ?></b><p class="text-xs text-ink-500 mt-0.5"><?= e(t('كل مرة دخل فيها مدير المنصة إلى الشركة أو بحساب أحد أعضائها خلال سنة. يظهر للمالك فقط.')) ?></p></div>
          <?php foreach ($sup as $s): ?><div class="px-5 py-3 border-b last:border-0 border-ink-100 flex flex-wrap items-start gap-x-3 gap-y-1 text-sm">
            <span class="flex-1" style="min-width:220px"><b class="text-ink-900"><?= e($s['as'] !== '' ? t('دخول بحساب %s', $s['as']) : t('دخول إلى الشركة')) ?></b> <span class="text-ink-600"><?= e($s['by'] !== '' ? $s['by'] : t('مدير المنصة')) ?></span>
              <span class="block text-xs text-ink-500"><?= e(implode(' · ', array_filter([$s['why'] !== '' ? t('السبب: %s', $s['why']) : '', $s['n'] !== null ? t('عمليات مسجّلة خلال الساعتين: %s', $s['n']) : '']))) ?></span></span>
            <bdi class="text-xs text-ink-500" dir="ltr"><?= e(fmt_date($s['at'] . 'Z', 'd/m/Y h:i A')) ?></bdi></div><?php endforeach; ?>
          <?php if (!$sup): ?><p class="px-5 py-4 text-sm text-ink-500"><?= e(t('لم يدخل دعم المنصة إلى شركتك خلال سنة.')) ?></p><?php endif; ?>
        </div><?php endif; ?>
        <div class="card overflow-hidden" data-tp="sec" hidden>
          <div class="px-5 py-4 border-b border-ink-100"><b class="text-ink-900"><?= e(t('سجل تغييرات الفريق')) ?></b><p class="text-xs text-ink-500 mt-0.5"><?= e(t('آخر 25 تغييرًا: الدعوات والأدوار والإزالة ونقل الملكية.')) ?></p></div>
          <?php $tl = ['team.invite' => t('دعوة بالبريد'), 'team.invite_link' => t('إنشاء رابط عام'), 'team.resend' => t('إعادة إرسال دعوة'), 'team.extend' => t('تمديد رابط'), 'team.revoke' => t('إلغاء رابط أو دعوة'), 'team.cancel_invite' => t('إلغاء دعوة معلّقة'), 'team.role' => t('تغيير دور عضو'), 'team.role_temp' => t('إعطاء دور مؤقت'), 'team.role_temp_end' => t('انتهاء دور مؤقت'), 'team.preview' => t('معاينة كعضو'), 'team.remove' => t('إزالة عضو'), 'team.role_create' => t('إنشاء دور'), 'team.role_update' => t('تعديل دور'), 'team.role_delete' => t('حذف دور'), 'team.transfer_ownership' => t('نقل الملكية'), 'team.acc_perm' => t('تحديد حسابات عضو'), 'invite.accept' => t('قبول دعوة'), 'invite.decline' => t('رفض دعوة'), 'team.leave' => t('مغادرة عضو')];
            $nm = []; foreach ($members as $mm) $nm[(int)$mm['id']] = $mm['name'];
            if (!$tlog): ?><p class="p-6 text-center text-sm text-ink-500"><?= e(t('لا توجد تغييرات مسجّلة بعد.')) ?></p><?php endif;
            foreach ($tlog as $lg): $det = (string)$lg['details']; $byUid = in_array($lg['action'], ['team.role', 'team.role_temp', 'team.role_temp_end', 'team.preview', 'team.remove', 'team.acc_perm', 'team.resend', 'team.cancel_invite'], true); // هذه فقط تبدأ تفاصيلها برقم مستخدم
              if ($byUid && preg_match('/^(\d+)\b(.*)$/', $det, $mm2) && isset($nm[(int)$mm2[1]])) $det = $nm[(int)$mm2[1]] . ($lg['action'] === 'team.acc_perm' ? str_replace('->', is_rtl() ? '←' : '→', acc_perm_say($mm2[2])) : $mm2[2]);
              if (in_array($lg['action'], ['team.role', 'team.role_temp', 'team.role_temp_end', 'team.invite_link'], true)) $det = preg_replace_callback('/(?<![\w@.])(r\d+|owner|editor)(?![\w@.])/', function ($x) { return role_label($x[1]); }, $det); ?>
            <div class="px-5 py-2.5 border-b last:border-0 border-ink-100 flex flex-wrap items-center gap-2 text-sm">
              <b class="text-ink-900"><?= e($tl[$lg['action']] ?? $lg['action']) ?></b><span class="text-ink-600" dir="auto"><?= e(mb_strimwidth($det, 0, $lg['action'] === 'team.acc_perm' ? 240 : 90, '…')) ?></span>
              <span class="ms-auto text-xs text-ink-500"><?= e((string)($lg['name'] ?: t('النظام'))) ?> · <span dir="ltr"><?= e(fmt_date($lg['created_at'] . ' UTC', 'd/m/Y H:i')) ?></span></span>
            </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php /* مين يقدر يعمل إيه - مقارنة سريعة للأدوار */
        $matrixRoles = [['owner', t('صاحب الشركة'), all_permissions()]];
        foreach (workspace_roles() as $rk => $r) $matrixRoles[] = [$rk, $r['name'], $r['permissions']];
        ?>
        <!-- الأدوار والصلاحيات: قائمة الأدوار بجانب محرر واحد، والمقارنة في المكان نفسه -->
        <?php
          $counts = []; foreach ($members as $m) if ($m['status'] === 'active') $counts[$m['role']] = ($counts[$m['role']] ?? 0) + 1;
          $nMem = function (int $n) use ($plu) { return $n ? $plu($n, ['عضو واحد', 'عضوان', 'أعضاء', 'عضوًا', 'member', 'members']) : t('بلا أعضاء'); };
          $rlRoles = [];
          foreach ($matrixRoles as [$rk, $rname, $rperms]) { $rk = (string)$rk; $cn = (int)($counts[$rk] ?? 0); $own = $rk === 'owner';
              $rlRoles[] = ['k' => $rk, 'id' => $own ? 0 : (int)substr($rk, 1), 'n' => (string)$rname, 'p' => array_values(array_intersect($rperms, all_permissions())), 'm' => $nMem($cn),
                  'ro' => $own ? t('للمالك كل الصلاحيات دائمًا.') : ($myRtV ? t('دورك الحالي مؤقت، فالأدوار للعرض فقط.') : ($aboveV($rk) ? t('هذا الدور فيه صلاحيات أعلى من صلاحياتك.') : '')),
                  'ask' => $cn ? t('يسري التعديل فورًا على أصحاب هذا الدور (%s). هل تحفظ؟', $nMem($cn)) : '', 'del' => t('حذف الدور "%s"؟ لا يُحذف الدور إن كان لدى عضو أو في دعوة.', $rname)]; }
          $plabel = []; foreach (permission_catalog() as $ps) $plabel += $ps; $hints = permission_hints(); $riskL = perm_risk_labels(); $mine = array_values($myPermsV);
          $rlCfg = ['roles' => $rlRoles, 'with' => PERM_WITH, 'needs' => perm_needs(), 'l' => $plabel, 'mine' => $mine, 'canNew' => !$myRtV, 'tpl' => array_map(function ($x) { return ['k' => $x[0], 'n' => $x[1], 'p' => $x[3]]; }, role_templates()),
              'risk' => array_keys(PERM_RISK), 'T' => ['of' => t('%1 من %2'), 'new' => t('دور جديد'), 'none' => t('لا تغييرات'), 'chg' => t('تغييرات لم تُحفظ: %s'), 'pick' => t('صلاحيات مختارة: %s. لم يُحفظ شيء بعد.'), 'pick0' => t('لم تختر أي صلاحية بعد.'), 'sens' => t('منها حساسة: %s'),
                  'save' => t('حفظ الدور'), 'create' => t('إنشاء الدور'), 'auto' => t('مفعّلة تلقائيًّا لأنها جزء من «%s».'), 'lock' => t('لا يمكن إيقافها وحدها لأنها جزء من «%s». أوقف تلك أولًا.'), 'joined' => t('فُعّلت معها: %s'), 'need' => t('لا تعمل وحدها. تحتاج أيضًا إلى «%s».'), 'needGo' => t('فعّلها'), 'sep' => is_rtl() ? '، ' : ', ',
                  'leave' => t('في هذا الدور تغييرات لم تُحفظ. هل تتركها؟'), 'leaveOk' => t('ترك التغييرات'), 'stay' => t('متابعة التعديل'), 'refill' => t('يستبدل هذا ما اخترته في النموذج. هل تتابع؟'), 'refillOk' => t('استبدال'), 'skip' => t('لم تُضف صلاحيات ليست في دورك: %s'), 'copy' => t('نسخة من %s'), 'openAll' => t('فتح كل الأقسام'), 'shutAll' => t('طي كل الأقسام'), 'dot' => t('تغييرات لم تُحفظ')]];
        ?>
        <div class="card" id="roles" data-tp="roles" data-cfg="<?= e(json_encode($rlCfg, JSON_UNESCAPED_UNICODE)) ?>" hidden>
          <div class="rl-top">
            <div class="min-w-0"><b class="text-ink-900"><?= e(t('الأدوار والصلاحيات')) ?></b>
              <p class="text-xs text-ink-500 mt-0.5"><?= e(t('أنشئ أدوارًا بأسماء من اختيارك، وحدّد لكل دور ما يستطيع فعله.')) ?></p></div>
            <div class="rl-acts"><button type="button" class="btn-ghost" id="rl-cmp-b" aria-pressed="false" aria-controls="rl-cmp"><?= ui_icon('kanban', 'w-4 h-4') ?><span data-a><?= e(t('مقارنة الأدوار')) ?></span><span data-b hidden><?= e(t('العودة إلى التحرير')) ?></span></button>
              <?php if (!$myRtV): ?><button type="button" class="btn-primary" data-rl-new><?= ui_icon('plus', 'w-4 h-4') ?><?= e(t('دور جديد')) ?></button><?php endif; ?></div>
          </div>
          <div class="rl-body" id="rl-body">
            <nav class="rl-list" aria-label="<?= e(t('قائمة الأدوار')) ?>">
              <?php foreach ($rlRoles as $i => $r): ?>
                <button type="button" class="rl-item" data-r="<?= $i ?>"><span class="rl-av<?= $i ? '' : ' own' ?>"><?= e(mb_substr($r['n'], 0, 1)) ?></span>
                  <span class="min-w-0 flex-1"><b><bdi><?= e($r['n']) ?></bdi></b><small><?= e($plu(count($r['p']), ['صلاحية واحدة', 'صلاحيتان', 'صلاحيات', 'صلاحية', 'permission', 'permissions']) . ' · ' . $r['m']) ?></small></span>
                  <i class="rl-dot" hidden title="<?= e(t('تغييرات لم تُحفظ')) ?>"></i><?= $r['ro'] !== '' ? '<span title="' . e(t('للعرض فقط')) . '">' . ui_icon('lock', 'w-4 h-4 text-ink-400') . '</span>' : '' ?><span class="rl-go"><?= ui_icon('chevron', 'w-4 h-4 text-ink-400 rtl:rotate-180') ?></span></button>
              <?php endforeach; ?>
              <?php if (count($rlRoles) === 1): ?><p class="text-xs text-ink-500 px-3 py-2"><?= e(t('لم تنشئ أدوارًا بعد. ابدأ من قالب جاهز وعدّله كما تريد.')) ?></p><?php endif; ?>
            </nav>
            <form method="post" class="rl-ed" id="rl-form" data-fx-reload novalidate>
              <?= csrf_field() ?><input type="hidden" name="action" value="role_save"><input type="hidden" name="pv" value="5"><input type="hidden" name="role_id" value="0">
              <button type="button" class="rl-back" data-rl-back><?= ui_icon('chevron', 'w-4 h-4 rtl:rotate-0 rotate-180') ?><?= e(t('كل الأدوار')) ?></button>
              <div class="rl-hd">
                <label class="rl-name"><span class="label"><?= e(t('اسم الدور')) ?></span><input name="name" maxlength="80" class="input" autocomplete="off" dir="auto" placeholder="<?= e(t('مثلًا: خدمة العملاء')) ?>"></label>
                <h3 class="rl-title" hidden><bdi></bdi></h3>
                <div class="rl-acts"><button type="button" class="btn-ghost" data-rl-copy><?= ui_icon('copy', 'w-4 h-4') ?><?= e(t('إنشاء نسخة')) ?></button>
                  <button class="btn-ghost text-red-600" name="action" value="role_delete" data-rl-del data-confirm-danger><?= ui_icon('trash', 'w-4 h-4') ?><?= e(t('حذف الدور')) ?></button></div>
              </div>
              <p class="rl-ro" id="rl-ro" hidden><?= ui_icon('lock', 'w-4 h-4') ?><span></span></p>
              <div class="rl-start" id="rl-start" hidden>
                <b><?= e(t('ابدأ من قالب')) ?></b>
                <div class="rl-tpls"><?php foreach (role_templates() as $i => $x): ?><button type="button" data-tpl="<?= $i ?>" aria-pressed="false"><b><?= e($x[1]) ?></b><small><?= e($x[2]) ?></small></button><?php endforeach; ?></div>
                <?php if (count($rlRoles) > 1): ?><label class="rl-from"><span><?= e(t('أو من نسخة دور موجود')) ?></span><select class="input" id="rl-from"><option value=""><?= e(t('اختر الدور')) ?></option><?php foreach ($rlRoles as $i => $r) if ($i): ?><option value="<?= $i ?>"><?= e($r['n']) ?></option><?php endif; ?></select></label><?php endif; ?>
              </div>
              <div class="rl-tools">
                <span class="rl-q"><?= ui_icon('search', 'w-4 h-4') ?><input type="search" class="input" id="rl-q" autocomplete="off" placeholder="<?= e(t('ابحث في الصلاحيات')) ?>" aria-label="<?= e(t('ابحث في الصلاحيات')) ?>"></span>
                <button type="button" class="rl-chip" id="rl-on" aria-pressed="false"><?= ui_icon('check', 'w-4 h-4') ?><?= e(t('المفعّل فقط')) ?></button>
                <button type="button" class="rl-chip" id="rl-fold"></button>
                <span class="rl-tot" id="rl-tot"></span>
              </div>
              <div class="rl-secs" id="rl-secs">
                <?php $gi = 0; foreach (permission_catalog() as $group => $perms): $gn = count(array_intersect(array_keys($perms), array_keys(PERM_RISK))); ?>
                  <section class="rl-sec" data-g="<?= $gi ?>">
                    <div class="rl-sh"><button type="button" class="rl-tg" aria-expanded="false" aria-controls="rl-g<?= $gi ?>"><span class="rl-ic"><?= ui_icon(PERM_ICONS[$gi] ?? 'grid', 'w-4 h-4') ?></span><b><?= e($group) ?></b><span class="rl-n"></span><?= ui_icon('chevron-down', 'w-4 h-4 rl-cv') ?></button>
                      <input type="checkbox" class="ui-switch rl-all" aria-label="<?= e(t('تفعيل كل صلاحيات قسم %s', $group)) ?>"></div>
                    <div class="rl-ps" id="rl-g<?= $gi ?>" hidden>
                      <?php foreach ($perms as $pk => $pl): $no = !in_array($pk, $mine, true); ?>
                        <label class="rl-p" data-k="<?= e($pk) ?>"<?= $no ? ' data-no' : '' ?>><input type="checkbox" name="perms[]" value="<?= e($pk) ?>"><span class="min-w-0">
                          <span class="rl-pl"><?= e($pl) ?><?php foreach (PERM_RISK[$pk] ?? [] as $rk): ?><em class="rl-risk"><?= ui_icon('alert', 'w-3 h-3') ?><?= e($riskL[$rk]) ?></em><?php endforeach; ?></span>
                          <small><?= e($hints[$pk] ?? '') ?></small>
                          <?php if (isset(PERM_WITH[$pk])): ?><small class="rl-w"><?= e(t('تُفعَّل معها: %s', implode(is_rtl() ? '، ' : ', ', array_map(function ($x) use ($plabel) { return $plabel[$x] ?? $x; }, PERM_WITH[$pk])))) ?></small><?php endif; ?>
                          <?php if ($no): ?><small class="rl-w rl-no"><?= e(t('ليست ضمن صلاحياتك، فلا يمكنك منحها.')) ?></small><?php endif; ?>
                          <small class="rl-why" hidden></small></span></label>
                      <?php endforeach; ?>
                    </div>
                  </section>
                <?php $gi++; endforeach; ?>
                <p class="rl-empty" id="rl-empty" hidden><?= e(t('لا توجد صلاحيات تطابق بحثك.')) ?> <button type="button" class="link" id="rl-clr"><?= e(t('مسح البحث والتصفية')) ?></button></p>
              </div>
              <div class="rl-bar" id="rl-bar"><span class="rl-st" role="status"></span><button type="button" class="btn-ghost" data-rl-undo><?= e(t('تراجع')) ?></button><button class="btn-primary" data-rl-save></button></div>
            </form>
          </div>
          <div id="rl-cmp" hidden>
            <div class="rl-ch"><p class="text-xs text-ink-500"><?= e(t('عدد الصلاحيات لكل دور في كل قسم. اضغط على القسم لعرض التفاصيل، أو على اسم الدور لفتحه.')) ?></p>
              <?php if (count($matrixRoles) > 2): ?><button type="button" class="rl-chip" id="rl-diff" aria-pressed="false"><?= ui_icon('filter', 'w-4 h-4') ?><?= e(t('الفروق بين الأدوار فقط')) ?></button><?php endif; ?></div>
            <div class="overflow-x-auto rl-mx">
              <table class="w-full text-sm" data-no-search data-no-sort>
                <thead><tr><th><?= e(t('القسم')) ?></th><?php foreach ($matrixRoles as $i => $r): ?><th><button type="button" class="link" data-rl-open="<?= $i ?>" dir="auto"><?= e($r[1]) ?></button></th><?php endforeach; ?></tr></thead>
                <?php foreach (permission_catalog() as $group => $perms): ?>
                  <tbody>
                    <tr class="rl-mg"><td><button type="button" aria-expanded="false"><?= ui_icon('chevron-down', 'w-4 h-4 rl-cv') ?><?= e($group) ?></button></td>
                      <?php foreach ($matrixRoles as $r): $n = count(array_intersect(array_keys($perms), $r[2])); ?><td><span class="rl-mn<?= $n === count($perms) ? ' full' : ($n ? '' : ' nil') ?>"><?= e(t('%1$s من %2$s', $n, count($perms))) ?></span></td><?php endforeach; ?></tr>
                    <?php foreach ($perms as $pk => $pl): $hv = array_map(function ($r) use ($pk) { return in_array($pk, $r[2], true); }, array_slice($matrixRoles, 1)); ?>
                      <tr class="rl-mp" hidden<?= count(array_unique($hv)) > 1 ? ' data-df' : '' ?>><td><?= e($pl) ?></td><?php foreach ($matrixRoles as $r): $y = in_array($pk, $r[2], true); ?><td><span class="<?= $y ? 'rl-y' : 'rl-no' ?>" role="img" aria-label="<?= e($y ? t('مفعّلة') : t('غير مفعّلة')) ?>"><?= $y ? '✓' : '·' ?></span></td><?php endforeach; ?></tr>
                    <?php endforeach; ?>
                  </tbody>
                <?php endforeach; ?>
              </table>
              <p class="rl-empty" id="rl-same" hidden><?= e(t('لا فروق: كل الأدوار لها الصلاحيات نفسها.')) ?></p>
            </div>
          </div>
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
              <select name="my_role" class="input" required><option value=""><?= e(t('اختر الدور')) ?></option><?php foreach (role_options() as $rk => $rl): if ($rk === 'owner') continue; ?><option value="<?= e($rk) ?>"><?= e($rl) ?></option><?php endforeach; ?></select></label>
          </div>
          <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirm" value="1" class="mt-0.5 w-4 h-4"> <span><?= e(t('أفهم أنني سأفقد صلاحيات المالك، وأن المالك الجديد وحده يستطيع إعادتها إليّ.')) ?></span></label>
          <label class="block max-w-sm"><span class="label"><?= e(t('كلمة مرورك للتأكيد')) ?></span><input type="password" name="current" required autocomplete="current-password" class="input" dir="ltr"></label>
          <button class="btn-ghost text-amber-700"><?= e(t('نقل الملكية')) ?></button>
        </form>
        <?php elseif (is_ws_owner()): ?>
        <div class="card p-8 text-center text-sm text-ink-600" id="transfer" data-tp="own" hidden><b class="block text-ink-900 mb-1"><?= e(t('نقل ملكية الشركة')) ?></b><?= e(t('لا يوجد عضو آخر نشط تنقل إليه الملكية. ادعُ عضوًا أولًا، وبعد قبوله الدعوة يظهر هنا.')) ?><br><button type="button" class="btn-primary mt-3" data-tmx-inv><?= e(t('دعوة عضو')) ?></button></div>
        <?php endif; ?>

        <?php $apInv = acc_perm_map(); $laMap = inv_acc_map((int)$w['id']); $invAcc = function (array $x) use ($plu): string { return $x ? e(t('الحسابات المسموحة: %s', $plu(count($x), ['حساب واحد', 'حسابان', 'حسابات', 'حسابًا', 'account', 'accounts']))) . ' · ' : ''; };
          if ($pend): ?>
        <div class="card overflow-hidden" data-tp="inv" hidden>
          <div class="px-5 py-4 border-b border-ink-100"><b class="text-ink-900"><?= e(t('دعوات بانتظار الموافقة')) ?></b><p class="text-xs text-ink-500 mt-0.5"><?= e(t('دعوات أُرسلت بالبريد. تنتهي الدعوة بعد 30 يومًا إن لم يُردّ عليها.')) ?></p></div>
          <?php foreach ($pend as $m): $left = 30 - (int)floor((time() - strtotime((string)$m['joined_at'])) / 86400); ?>
            <div class="px-5 py-3 border-b last:border-0 border-ink-100 flex flex-wrap items-center gap-2 text-sm">
              <div class="flex-1 min-w-[180px]"><b class="text-ink-900" dir="ltr"><?= e($m['email']) ?></b> · <?= e(role_label($m['role'])) ?>
                <div class="text-xs text-ink-500"><?= $invAcc($apInv[(int)$m['id']] ?? []) ?><span class="<?= $left <= 3 ? 'text-amber-700' : '' ?>"><?= e($left > 0 ? t('تنتهي بعد %s', $plu($left, ['يوم', 'يومين', 'أيام', 'يومًا', 'day', 'days'])) : t('انتهت مهلتها. أعد إرسالها لتجديدها.')) ?></span></div></div>
              <input type="hidden" id="pinv<?= (int)$m['id'] ?>" value="<?= e(inv_link((int)$w['id'], (int)$m['id'], (string)$m['email'], base_url())) ?>">
              <button type="button" data-copy="#pinv<?= (int)$m['id'] ?>" class="btn-ghost !py-1.5 text-xs"><?= e(t('نسخ الرابط')) ?></button>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="resend"><input type="hidden" name="user_id" value="<?= (int)$m['id'] ?>"><button class="btn-ghost !py-1.5 text-xs"><?= e(t('إعادة الإرسال')) ?></button></form>
              <form method="post" data-confirm="<?= e(t('إلغاء دعوة %s؟', $m['email'])) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="cancel_pending"><input type="hidden" name="user_id" value="<?= (int)$m['id'] ?>"><button class="text-red-600 rounded-lg px-3 py-1.5 hover:bg-red-50"><?= e(t('إلغاء الدعوة')) ?></button></form>
            </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div data-tp="inv" hidden><?php if (!$links && !$pend): ?><div class="card p-10 text-center text-sm text-ink-500"><?= e(t('لا توجد دعوات ولا روابط فعّالة.')) ?><br><button type="button" class="btn-primary mt-3" data-tmx-inv><?= e(t('دعوة عضو')) ?></button></div><?php endif; ?></div>
        <?php if ($links): ?>
        <div class="card overflow-hidden" data-tp="inv" hidden>
          <div class="px-5 py-4 border-b border-slate-200 font-bold"><?= e(t('روابط الدعوة الفعّالة')) ?></div>
          <?php foreach ($links as $l): $id = 'inv' . (int)$l['id']; $dl = max(1, (int)ceil((strtotime($l['expires_at']) - time()) / 86400)); // الروابط هنا غير منتهية بحكم الاستعلام ?>
            <div class="px-5 py-3 border-b last:border-0 border-slate-100 flex flex-wrap items-center gap-2 text-sm">
              <div class="flex-1 min-w-[180px]">
                <?= $l['email'] ? t('لـ <span dir="ltr">') . e($l['email']) . '</span>' : t('رابط عام (لأي شخص لديه الرابط)') ?> · <?= e(role_label($l['role'])) ?>
                <div class="text-xs <?= $dl <= 1 ? 'text-amber-700' : 'text-ink-500' ?>"><?= $invAcc((array)($laMap[(int)$l['id']] ?? [])) ?><?= e(t('متبقٍّ %s', $plu($dl, ['يوم واحد', 'يومان', 'أيام', 'يومًا', 'day', 'days']))) ?> · <?= e(fmt_date($l['expires_at'] . ' UTC', 'd/m/Y')) ?><?php if (!$l['email']): ?> · <?= e($l['max_uses'] ? t('انضم %s من %s', (int)$l['uses'], (int)$l['max_uses']) : t('انضم %s · بلا حد', (int)$l['uses'])) ?> · <span class="text-amber-700"><?= e(t('يدخل أي شخص لديه الرابط')) ?></span><?php endif; ?></div>
              </div>
              <?php $lOk = is_ws_owner() || ($l['role'] !== 'owner' && !array_diff(role_permissions((string)$l['role'], (int)ws('id')), array_filter(all_permissions(), 'can'))); if (!$lOk): ?><span class="text-xs text-ink-500"><?= e(t('دور هذا الرابط أعلى من دورك، فلا يظهر لك.')) ?></span></div><?php continue; endif; ?>
              <input type="hidden" id="<?= $id ?>" value="<?= e(invite_url($l['token'])) ?>">
              <button type="button" data-copy="#<?= $id ?>" class="btn-ghost !py-1.5 text-xs"><?= e(t('نسخ الرابط')) ?></button>
              <a class="btn-ghost !py-1.5 text-xs" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode(t('انضم إلى فريق %s على المنصة من هذا الرابط:', $w['name']) . ' ' . invite_url($l['token'])) ?>"><?= e(t('واتساب')) ?></a>
              <?php if ($l['email']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="resend"><input type="hidden" name="invite_id" value="<?= (int)$l['id'] ?>"><button class="btn-ghost !py-1.5 text-xs"><?= e(t('إعادة الإرسال')) ?></button></form><?php endif; ?>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="extend"><input type="hidden" name="invite_id" value="<?= (int)$l['id'] ?>"><button class="btn-ghost !py-1.5 text-xs"><?= e(t('تمديد أسبوعًا')) ?></button></form>
              <form method="post" data-confirm="<?= e(t('إلغاء هذا الرابط؟ لن يستطيع أحد الانضمام به بعد ذلك.')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="revoke"><input type="hidden" name="invite_id" value="<?= (int)$l['id'] ?>">
                <button class="text-red-600 rounded-lg px-3 py-1.5 hover:bg-red-50"><?= e(t('إلغاء')) ?></button></form>
            </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>

      <?php $accBox = function () { ?><div class="tm-accb" data-accbox><label><input type="radio" name="acc_mode" value="all" checked> <span><b><?= e(t('كل الحسابات')) ?></b><small><?= e(t('ومنها ما يُربط لاحقًا.')) ?></small></span></label>
            <label><input type="radio" name="acc_mode" value="some"> <span><b><?= e(t('حسابات محددة')) ?></b><small><?= e(t('يرى هذه الحسابات ويعمل عليها فقط: المنشورات والرسائل والتحليلات.')) ?></small></span></label>
            <div data-some hidden><input type="search" class="input !mt-0 !py-1 text-xs" data-accq hidden placeholder="<?= e(t('ابحث في الحسابات…')) ?>" aria-label="<?= e(t('ابحث في الحسابات…')) ?>"><div class="tm-accl" data-acclist></div></div>
            <p class="text-[11px] text-ink-500"><?= e(t('من يدير الفريق يرى كل الحسابات دائمًا.')) ?></p></div><?php };
      $accSel = function () use ($zAccs, $zErr, $accBox) { if (!$zAccs) { if ($zErr) echo '<p class="text-xs text-amber-700" role="note">' . e(t('تعذر تحميل الحسابات الآن، فسيرى العضو كل الحسابات عند انضمامه. تستطيع تحديدها له من تبويب الأعضاء.')) . '</p>'; return; } ?>
          <details class="rounded-xl border border-ink-200" data-accd><summary class="cursor-pointer px-3 py-2 text-sm"><?= e(t('الحسابات المسموحة')) ?>: <b data-accn data-every="<?= e(t('كل الحسابات')) ?>"><?= e(t('كل الحسابات')) ?></b></summary>
            <div class="px-3 pb-3"><?php $accBox(); ?></div></details>
      <?php }; ?>
      <dialog id="tmx-dlg" class="wsx-dlg" aria-labelledby="tmx-dlg-h"><div class="p-6 space-y-4"><button type="button" class="wsx-x" data-tmx-close aria-label="<?= e(t('إغلاق')) ?>">✕</button>
        <h2 class="font-bold text-lg text-ink-900" id="tmx-dlg-h"><?= e(t('دعوة عضو جديد')) ?></h2>
        <div class="wsx-seg" id="tmx-iseg"><button type="button" class="on" data-i="e" aria-pressed="true"><?= e(t('بالبريد')) ?></button><button type="button" data-i="l" aria-pressed="false"><?= e(t('رابط عام')) ?></button></div>
        <form method="post" class="space-y-3" data-i="e" data-no-ajax>
          <?= csrf_field() ?><input type="hidden" name="action" value="invite_email">
          <input name="email" type="email" required placeholder="<?= e(t('البريد الإلكتروني')) ?>" aria-label="<?= e(t('البريد الإلكتروني')) ?>" class="input" dir="ltr">
          <?php if (!preg_match('/<option[^>]* value="r|<option value="r/', $sl = $select(true))): ?><p class="text-sm text-ink-600" role="note"><?= e($noRole) ?></p><?php else: echo $sl; ?>
          <p class="tm-rdesc text-[11px] text-ink-500"></p>
          <?php $accSel(); ?>
          <button class="btn-primary w-full"><?= e(t('إرسال الدعوة')) ?></button>
          <p class="text-xs text-ink-500"><?= e(t('نرسل إليه الدعوة بالبريد، وتتابعها من تبويب «الدعوات».')) ?></p><?php endif; ?>
        </form>

        <form method="post" class="space-y-3" data-i="l" hidden data-no-ajax>
          <?= csrf_field() ?><input type="hidden" name="action" value="invite_link">
          <?php if (!preg_match('/<option[^>]* value="r|<option value="r/', $sl = $select(true, true))): ?><p class="text-sm text-ink-600" role="note"><?= e(!preg_match('/<option[^>]* value="r/', $select(true)) ? $noRole : t('لا يوجد دور يصلح لرابط عام: كلها تتضمن صلاحيات إدارية. ادعُ العضو بالبريد.')) ?></p><?php else: echo $sl; ?>
          <p class="tm-rdesc text-[11px] text-ink-500"></p>
          <?php if (strpos($sl, '(' . e(t('بالبريد فقط')) . ')') !== false): ?><p class="text-xs text-ink-600" role="note"><?= e(t('الأدوار التي تدير الفريق أو إعدادات الشركة لا تُمنح برابط عام، لأن أي شخص يصله الرابط سيصبح مديرًا.')) ?> <button type="button" class="font-semibold text-brand-700 underline" onclick="document.querySelector('#tmx-iseg [data-i=e]').click()"><?= e(t('ادعُه بالبريد')) ?></button></p><?php endif; ?>
          <select name="days" class="input" aria-label="<?= e(t('مدة صلاحية الرابط')) ?>">
            <option value="1"><?= e(t('صالح يوم واحد')) ?></option><option value="3"><?= e(t('صالح 3 أيام')) ?></option><option value="7" selected><?= e(t('صالح أسبوع')) ?></option><option value="14"><?= e(t('صالح أسبوعين')) ?></option><option value="30"><?= e(t('صالح شهر')) ?></option>
          </select>
          <select name="max" class="input" aria-label="<?= e(t('أقصى عدد للمنضمين')) ?>">
            <?php foreach ([1, 5, 10, 25, 100] as $mx): ?><option value="<?= $mx ?>" <?= $mx === 10 ? 'selected' : '' ?>><?= e(t('أقصى عدد: %s', $plu($mx, ['منضم واحد', 'منضمان', 'منضمين', 'منضمًّا', 'person', 'people']))) ?></option><?php endforeach; ?>
          </select>
          <?php $accSel(); ?>
          <button class="btn-primary w-full"><?= e(t('إنشاء الرابط')) ?></button>
          <p class="text-xs text-ink-500"><?= e(t('يستطيع أي شخص لديه الرابط الانضمام إلى الشركة، فأرسله لمن تثق بهم فقط وألغِه عند الانتهاء.')) ?></p><?php endif; ?>
        </form>
      </div></dialog>
    </div>
    <?php $rc = []; foreach ($matrixRoles as $r) { $gs = []; foreach (permission_catalog() as $g => $ps) if (array_intersect(array_keys($ps), $r[2])) $gs[] = $g; $rc[$r[0]] = t('%s صلاحية من %s', count($r[2]), count(all_permissions())) . ($gs ? ' · ' . implode(is_rtl() ? '، ' : ', ', array_slice($gs, 0, 8)) . (count($gs) > 8 ? '…' : '') : ''); } ?>
    <?php if ($zAccs && $accBox): $ic = []; $al = []; foreach ($zAccs as $za) { $p = (string)($za['platform'] ?? ''); $ic[$p] = $ic[$p] ?? platform_icon($p, 'w-4 h-4'); $al[] = [(string)$za['_id'], $p, (string)($za['displayName'] ?? $za['username'] ?? '')]; } ?>
    <dialog id="tm-acc" class="mk-dlg" aria-labelledby="tm-acc-t"><form method="post" data-no-ajax class="p-6 grid gap-4"><?= csrf_field() ?><input type="hidden" name="action"><input type="hidden" name="op" value="accs"><input type="hidden" name="user_id"><input type="hidden" name="uids">
      <h3 class="font-bold text-lg" id="tm-acc-t"><?= e(t('الحسابات المسموحة')) ?> · <bdi id="tm-acc-n"></bdi></h3><?php $accBox(); ?>
      <div class="flex justify-end gap-2"><button type="button" class="btn-ghost" data-x><?= e(t('إلغاء')) ?></button><button class="btn-primary"><?= e(t('حفظ')) ?></button></div></form></dialog>
    <?php endif; ?>
    <script>window.TMACC = <?= json_encode(['l' => $al ?? [], 'ic' => $ic ?? (object)[], 'every' => t('كل الحسابات'), 'n' => t('محدد: %s'), 'pick' => t('اختر حسابًا واحدًا على الأقل، أو اختر «كل الحسابات».'), 'many' => t('أعضاء محددون: %s'), 'role' => t('تغيير دور الأعضاء المحددين (%1) إلى «%2»؟ يسري التغيير فورًا.'), 'go' => t('تغيير')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script><script src="assets/team-acc.js?v=<?= asset_v('assets/team-acc.js') ?>"></script>
    <dialog id="tm-rt" class="mk-dlg" aria-labelledby="tm-rt-t"><form method="post" data-no-ajax class="p-6 grid gap-4"><?= csrf_field() ?><input type="hidden" name="user_id">
      <div><h3 class="font-bold text-lg" id="tm-rt-t"><?= e(t('دور مؤقت')) ?> · <bdi id="tm-rt-n"></bdi></h3><p class="text-sm text-ink-500 mt-1"><?= e(t('يعمل العضو بهذا الدور حتى نهاية اليوم المختار، ثم يعود إلى دوره الأصلي وحده ويصله إشعار.')) ?></p></div>
      <label class="block"><span class="label"><?= e(t('الدور المؤقت')) ?></span><select name="role" class="input" required><option value=""><?= e(t('اختر')) ?></option><?php foreach (role_options() as $rk => $rl): if ($rk === 'owner' || $aboveV((string)$rk)) continue; ?><option value="<?= e($rk) ?>"><?= e($rl) ?></option><?php endforeach; ?></select></label>
      <label class="block" for="tm-rt-u"><span class="label"><?= e(t('آخر يوم')) ?></span><input id="tm-rt-u" type="date" name="until" class="input" min="<?= e(fmt_date(gmdate('Y-m-d H:i:s') . 'Z', 'Y-m-d')) ?>" max="<?= e(fmt_date(gmdate('Y-m-d H:i:s', time() + 365 * 86400) . 'Z', 'Y-m-d')) ?>"></label>
      <div class="flex flex-wrap justify-end gap-2"><button class="btn-ghost text-red-600 me-auto" name="action" value="role_temp_end" formnovalidate id="tm-rt-e"><?= e(t('إنهاؤه الآن')) ?></button><button type="button" class="btn-ghost" data-x><?= e(t('إلغاء')) ?></button><button class="btn-primary" name="action" value="role_temp"><?= e(t('حفظ')) ?></button></div></form></dialog>
    <script>(function () { var d = document.getElementById('tm-rt'); if (!d) return; var f = d.querySelector('form'), u = document.getElementById('tm-rt-u');
      document.querySelectorAll('[data-rt]').forEach(function (b) { b.onclick = function () { f.user_id.value = b.dataset.rt; document.getElementById('tm-rt-n').textContent = b.dataset.n; [].forEach.call(f.role.options, function (o) { o.disabled = !!o.value && o.value === b.dataset.b; }); f.role.value = b.dataset.c; u.value = b.dataset.u; u.dispatchEvent(new Event('change', { bubbles: true })); document.getElementById('tm-rt-e').style.display = b.dataset.c ? '' : 'none'; d.showModal(); }; });
      d.querySelector('[data-x]').onclick = function () { d.close(); }; })();</script>
    <dialog id="tm-own" class="card p-5" style="max-width:420px;width:92vw" aria-labelledby="tm-own-t"><form method="post" class="grid gap-3"><?= csrf_field() ?><input type="hidden" name="action" value="role"><input type="hidden" name="role" value="owner"><input type="hidden" name="user_id" value="">
      <h2 id="tm-own-t" class="font-bold text-ink-900"><?= e(t('منح ملكية الشركة')) ?></h2><p class="text-sm text-ink-600" data-n></p>
      <label class="text-sm text-ink-700"><?= e(t('كلمة مرورك للتأكيد')) ?><input type="password" name="current" required autocomplete="current-password" class="input" dir="ltr"></label>
      <div class="flex gap-2 justify-end"><button type="button" class="btn-ghost" onclick="this.closest('dialog').close()"><?= e(t('إلغاء')) ?></button><button class="btn-primary"><?= e(t('منح الملكية')) ?></button></div></form></dialog>
    <script>
    (function () {
      var q = document.getElementById('tm-q'), rl = document.getElementById('tm-role'), RC = <?= json_encode($rc, JSON_UNESCAPED_UNICODE) ?>;
      var TM = <?= json_encode(['role' => t('تغيير دور %1 إلى «%2»؟ يسري التغيير فورًا.'), 'selfRole' => t('ستغيّر دورك أنت إلى «%2»، وقد تفقد الوصول إلى هذه الصفحة وإلى صلاحيات أخرى. هل تتابع؟'), 'ownerWarn' => t('سيملك كل الصلاحيات، ومنها إزالتك.'), 'change' => t('تغيير')], JSON_UNESCAPED_UNICODE) ?>;
      function f() {
        var s = (q.value || '').trim().toLowerCase(), r = rl.value, n = 0;
        document.querySelectorAll('.tm-row').forEach(function (x) { var ok = (!s || x.dataset.q.indexOf(s) > -1) && (!r || x.dataset.role === r); if (ok) n++; x.style.display = ok && n <= lim ? '' : 'none'; });
        document.getElementById('tm-none').style.display = n ? 'none' : '';
        document.getElementById('tm-more-w').hidden = n <= lim;
      }
      var lim = 30, so = document.getElementById('tm-sort');
      document.getElementById('tm-more').addEventListener('click', function () { lim += 30; f(); });
      document.getElementById('tm-clear').addEventListener('click', function () { q.value = ''; rl.value = ''; f(); });
      so.addEventListener('change', function () { var rows = [].slice.call(document.querySelectorAll('.tm-row')), k = so.value, par = rows[0] && rows[0].parentNode, ref = document.getElementById('tm-none'); if (!par) return;
        rows.sort(function (a, b) { return k === 'last' ? (+b.dataset.last) - (+a.dataset.last) : (k === 'role' ? a.dataset.rl.localeCompare(b.dataset.rl) || a.dataset.name.localeCompare(b.dataset.name) : a.dataset.name.localeCompare(b.dataset.name)); }).forEach(function (x) { par.insertBefore(x, ref); }); f(); });
      // الحفاظ على البحث/الفلتر ومكان التمرير بعد تغيير الدور (اللي بيعمل إعادة تحميل)
      var SK = 'tm-filter';
      function saveF(extra) { try { sessionStorage.setItem(SK, JSON.stringify(Object.assign({ q: q.value, r: rl.value }, extra || {}))); } catch (e) {} }
      q.addEventListener('input', f); rl.addEventListener('change', f);
      // تغيير الدور: تأكيد بنافذة المنصة، وإلغاء التأكيد يعيد القيمة السابقة
      document.addEventListener('change', function (e) {
        var sel = e.target; if (!sel.matches || !sel.matches('select[data-rsel]')) return;
        if (sel.value === 'owner' && sel.dataset.prev !== 'owner') { var od = document.getElementById('tm-own'), of = od.querySelector('form'); of.elements.user_id.value = sel.form.elements.user_id.value; of.elements.current.value = ''; od.querySelector('[data-n]').textContent = TM.role.replace('%1', sel.dataset.n).replace('%2', sel.options[sel.selectedIndex].text) + ' ' + TM.ownerWarn; sel.value = sel.dataset.prev; od.showModal(); of.elements.current.focus(); return; }
        var nw = sel.options[sel.selectedIndex].text, msg = (sel.dataset.self === '1' ? TM.selfRole : TM.role).replace('%1', sel.dataset.n).replace('%2', nw) + (sel.value === 'owner' ? ' ' + TM.ownerWarn : '');
        (window.fxAsk ? window.fxAsk(msg, { ok: TM.change, danger: sel.dataset.self === '1' || sel.value === 'owner' }) : Promise.resolve(window.confirm(msg))).then(function (y) {
          if (!y) { sel.value = sel.dataset.prev; return; }
          saveF({ y: window.scrollY || window.pageYOffset || 0 }); sel.form.submit();
        });
      }, true);
      try { var st = JSON.parse(sessionStorage.getItem(SK) || 'null'); sessionStorage.removeItem(SK); if (st && st.y != null) { if (st.q) q.value = st.q; if (st.r) rl.value = st.r; window.scrollTo(0, st.y); } } catch (e) {}
      f();
      var tb = document.getElementById('tmx-tabs');
      function tab(k) { tb.querySelectorAll('[data-t]').forEach(function (b) { b.classList.toggle('on', b.dataset.t === k); b.setAttribute('aria-selected', b.dataset.t === k ? 'true' : 'false'); }); tb.querySelectorAll('[data-t]').forEach(function (b) { b.tabIndex = b.dataset.t === k ? 0 : -1; }); document.querySelectorAll('[data-tp]').forEach(function (x) { x.hidden = x.dataset.tp !== k; }); try { history.replaceState(null, '', '#' + k); } catch (e) {} }
      tb.addEventListener('click', function (e) { var b = e.target.closest('[data-t]'); if (b) tab(b.dataset.t); });
      // إمكانية الوصول: ربط كل تبويب بلوحاته، والتنقل بالأسهم
      tb.querySelectorAll('[data-t]').forEach(function (b, i) { b.id = 'tmx-t-' + b.dataset.t; b.tabIndex = i ? -1 : 0; var ids = []; document.querySelectorAll('[data-tp="' + b.dataset.t + '"]').forEach(function (p, j) { if (!p.id) p.id = 'tmx-p-' + b.dataset.t + j; p.setAttribute('role', 'tabpanel'); p.setAttribute('aria-labelledby', b.id); ids.push(p.id); }); if (ids.length) b.setAttribute('aria-controls', ids.join(' ')); });
      tb.addEventListener('keydown', function (e) { var L = [].slice.call(tb.querySelectorAll('[data-t]')), i = L.indexOf(document.activeElement), rtl = document.documentElement.dir === 'rtl', d = { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1 }[e.key]; if (i < 0 || (!d && e.key !== 'Home' && e.key !== 'End')) return; e.preventDefault(); var n = e.key === 'Home' ? 0 : e.key === 'End' ? L.length - 1 : (i + d + L.length) % L.length; tab(L[n].dataset.t); L[n].focus(); });
      var h = (location.hash || '').slice(1); if (h === 'roles' || h === 'transfer') { if (h === 'transfer' && !tb.querySelector('[data-t="own"]')) h = ''; else tab(h === 'transfer' ? 'own' : 'roles'); } else if (tb.querySelector('[data-t="' + h + '"]')) tab(h);
      var dl = document.getElementById('tmx-dlg');
      document.querySelectorAll('[data-tmx-inv]').forEach(function (b) { b.addEventListener('click', function () { dl.showModal(); }); });
      dl.querySelector('[data-tmx-close]').addEventListener('click', function () { dl.close(); });
      var is = document.getElementById('tmx-iseg'); is.addEventListener('click', function (e) { var b = e.target.closest('[data-i]'); if (!b) return; is.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x === b); x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); dl.querySelectorAll('form[data-i]').forEach(function (f) { f.hidden = f.dataset.i !== b.dataset.i; }); });
      // وصف الدور تحت اختيار الدعوة
      document.querySelectorAll('.tm-rdesc').forEach(function (p) {
        var sel = p.parentNode.querySelector('select[name="role"]'); if (!sel) return;
        var upd = function () { p.textContent = RC[sel.value] || ''; }; sel.addEventListener('change', upd); upd();
      });
    })();
    </script><script src="assets/team-roles.js?v=<?= asset_v('assets/team-roles.js') ?>"></script>
    <?php
});
