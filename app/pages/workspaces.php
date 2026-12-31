<?php
/** شركاتي: إنشاء شركة، والرد على الدعوات، والمغادرة والحذف */
$pdo = db();
$me = current_user();

/** سجل نشاط شركة بعينها، لا الشركة المفتوحة الآن */
$wsLog = function (int $wid, string $a, string $d = '') use ($pdo, $me) {
    try { $pdo->prepare('INSERT INTO activity_log (user_id, workspace_id, action, details) VALUES (?, ?, ?, ?)')->execute([$me['id'], $wid, $a, mb_substr($d, 0, 2000)]); } catch (Throwable $e) {}
};
/** بريد قصير بلغة تلك الشركة. فشل البريد لا يوقف الإجراء */
$wsMail = function (int $wid, string $to, callable $txt) {
    try {
        with_lang((string)setting('ws_lang_' . $wid, '') ?: lang(), function () use ($to, $txt) {
            [$sub, $line] = $txt();
            send_mail($to, $sub, '<div dir="' . (lang() === 'ar' ? 'rtl' : 'ltr') . '" style="font-family:Tahoma,Arial,sans-serif;font-size:15px;line-height:1.8;color:#1f2937"><p>' . e($line) . '</p></div>');
        });
    } catch (Throwable $e) {}
};
/** مغادرة الشركة المفتوحة أو حذفها: لا يبقى في الجلسة شيء منها */
$wsForget = function (int $wid) {
    if ((int)($_SESSION['ws'] ?? 0) === $wid) unset($_SESSION['ws'], $_SESSION['mcp_new_token'], $_SESSION['acc_before']);
    user_workspaces(true);
};

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['iv'])) { // رابط الدعوة من البريد
    header('Referrer-Policy: no-referrer');
    if (!inv_open(in_str($_GET, 'iv', 80), $me)) flash('error', t('هذا الرابط يخص حسابًا آخر أو انتهت مدته. ادخل بالبريد الذي وصلته الدعوة، أو اطلب رابطًا جديدًا.'));
    redirect(url('workspaces'));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'add') {
        $name = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST['name'] ?? ''))), 0, 120);
        $adminCreate = is_admin(); // إنشاء من مدير المنصة: يُعتمد مباشرة ويُسجَّل إجراءً إداريًا
        $cc = strtoupper(preg_replace('/[^A-Za-z]/', '', (string)($_POST['country'] ?? ''))); $cAll = countries(); if (!isset($cAll[$cc])) $cc = '';
        $mail = mb_substr(trim((string)($_POST['email'] ?? '')), 0, 160); if ($mail === '') $mail = (string)$me['email'];
        $contact = mb_substr(trim((string)($_POST['contact'] ?? '')), 0, 120);
        $err = '';
        if (mb_strlen(preg_replace('/[\p{Cf}\p{Cc}\p{Z}\s]+/u', '', $name)) < 2) $err = t('اكتب اسم الشركة.');
        elseif (!$adminCreate && !filter_var($mail, FILTER_VALIDATE_EMAIL)) $err = t('بريد التواصل غير صحيح.');
        elseif (!$adminCreate && $contact !== '' && strlen(preg_replace('/\D/', '', $contact)) < 7) $err = t('رقم التواصل غير صحيح. اكتبه مع رمز الدولة.');
        elseif (!$adminCreate && $cc === '') $err = t('اختر الدولة.');
        $dup = function () use ($pdo, $me, $name, $adminCreate): string {
            $dq = $pdo->prepare("SELECT w.id, w.name, w.approval_status FROM workspaces w JOIN workspace_users wu ON wu.workspace_id = w.id WHERE wu.user_id = ? AND wu.role = 'owner' AND COALESCE(w.status, 'active') <> 'deleted'"); $dq->execute([$me['id']]); $err = '';
            $pend = 0; foreach ($dq->fetchAll() as $dr) { if ($dr['approval_status'] === 'pending_review') $pend++; if (mb_strtolower(trim((string)$dr['name'])) === mb_strtolower($name)) $err = t('لديك شركة أو طلب بالاسم نفسه.'); }
            if ($err === '' && !$adminCreate && $pend >= 3) $err = t('لديك 3 طلبات قيد المراجعة. انتظر الرد عليها أو ألغِ أحدها أولًا.');
            return $err;
        };
        if ($err === '') $err = $dup();
        // نافذتان معًا: صف المستخدم يُقفل، ويُعاد الفحص داخل المعاملة التي تنشئ الشركة
        if ($err === '') { $pdo->beginTransaction(); $pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE')->execute([$me['id']]); $err = $dup(); if ($err !== '') $pdo->rollBack(); }
        if ($err !== '') {
            $_SESSION['ws_add_err'] = $err; $_SESSION['ws_add_old'] = array_map(function ($v) { return mb_substr((string)$v, 0, 160); }, array_filter(array_intersect_key($_POST, array_flip(['name', 'admin_name', 'email', 'contact', 'country', 'biz_type'])), 'is_string'));
            flash('error', $err); redirect(url('workspaces', ['new' => 1]));
        }
        $tz = cx_tz($cc, in_str($_POST, 'tz', 60)); // المنشورات المجدولة والتقارير تعتمد عليه
        $meta = [
            'admin_name' => mb_substr(trim((string)($_POST['admin_name'] ?? '')), 0, 120) ?: (string)$me['name'],
            'email' => $mail,
            'contact' => $contact,
            'country' => $cc,
            'timezone' => $tz,
            'biz_type' => mb_substr(trim((string)($_POST['biz_type'] ?? '')), 0, 120),
            'plan' => '', // الباقة تحددها إدارة المنصة عند الاعتماد
            'submitted_at' => gmdate('Y-m-d H:i:s'),
        ];
        // الإنشاء كله في المعاملة التي بدأت مع الفحص: لا شركة بلا مالك عند أي خطأ
        try {
            $pdo->prepare("INSERT INTO workspaces (name, created_by, timezone, approval_status, sub_status, plan, legacy, reviewed_by, reviewed_at, request_meta)
                VALUES (?, ?, ?, ?, ?, ?, 0, ?, " . ($adminCreate ? 'NOW()' : 'NULL') . ", ?)")
                ->execute([$name, $me['id'], $tz,
                    $adminCreate ? 'approved' : 'pending_review',
                    $adminCreate ? 'active' : 'pending_payment',
                    $meta['plan'], $adminCreate ? $me['id'] : null,
                    json_encode($meta, JSON_UNESCAPED_UNICODE)]);
            $wid = (int)$pdo->lastInsertId();
            $pdo->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")
                ->execute([$wid, $me['id']]);
            if ($cc !== '') save_setting('country_' . $wid, $cc, $pdo);
            $pdo->prepare("INSERT INTO ws_approvals (workspace_id, admin_id, action, old_state, new_state) VALUES (?, ?, ?, ?, ?)")
                ->execute([$wid, $me['id'], $adminCreate ? 'admin_create' : 'request', null, $adminCreate ? 'approved' : 'pending_review']);
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('workspace.add: ' . $ex->getMessage());
            flash('error', t('تعذر إنشاء الطلب، ولم يُحفظ شيء. حاول مرة أخرى.'));
            redirect(url('workspaces', ['new' => 1]));
        }
        unset($_SESSION['ws_add_old']);
        user_workspaces(true);
        $wsLog($wid, 'workspace.add', $name);
        gr_keep((int)$me['id'], isset($_SESSION['grow']['v3']) ? $_SESSION['grow'] : null, $wid); // تقريره المجاني ينتظر تفعيل الشركة
        $_SESSION['ws'] = $wid; unset($_SESSION['mcp_new_token'], $_SESSION['acc_before']);
        if ($adminCreate) {
            flash('success', t('أُنشئت شركة «%s» واعتُمدت. اربطها من صفحة التكاملات لتبدأ.', $name));
            redirect(url('connectors'));
        }
        flash('success', t('استلمنا طلب شركة «%s»، وهو قيد المراجعة.', $name));
        redirect(url('ws_status', ['id' => $wid]));
    }

    // أثناء دخول مدير المنصة بحساب مستخدم: لا مغادرة ولا حذف ولا رد على دعوات باسمه
    if (!empty($_SESSION['impersonator']) && in_array($action, ['cancel_request', 'accept', 'decline', 'leave', 'delete'], true)) {
        flash('error', t('هذا الإجراء غير متاح أثناء الدخول بحساب مستخدم آخر.')); redirect(url('workspaces'));
    }

    if ($action === 'cancel_request') {
        // إلغاء الطلب متاح ما دام قيد المراجعة
        $st = $pdo->prepare("SELECT w.name, w.approval_status FROM workspaces w
            JOIN workspace_users wu ON wu.workspace_id = w.id
            WHERE w.id = ? AND wu.user_id = ? AND wu.role = 'owner' AND wu.status = 'active' AND COALESCE(w.status, 'active') <> 'deleted'");
        $st->execute([$id, $me['id']]);
        $row = $st->fetch();
        if (!$row) { flash('error', t('هذا الطلب غير موجود.')); redirect(url('workspaces')); }
        if (($row['approval_status'] ?? '') !== 'pending_review') { flash('error', t('لا يمكن إلغاء الطلب بعد مراجعته.')); redirect(url('ws_status', ['id' => $id])); }
        require_once ROOT_DIR . '/app/ws_purge.php';
        try { ws_purge($id); } catch (Throwable $ex) { error_log('workspace.cancel: ' . $ex->getMessage()); flash('error', t('تعذر إلغاء الطلب، ولم يتغير شيء. حاول مرة أخرى.')); redirect(url('workspaces')); }
        $wsLog($id, 'workspace.cancel_request', (string)$row['name']);
        $wsForget($id);
        flash('success', t('أُلغي الطلب.'));
        redirect(url('workspaces'));
    }

    if ($action === 'accept' || $action === 'decline') {
        $st = $pdo->prepare("SELECT wu.role, wu.invited_by, w.name, COALESCE(w.status, 'active') AS wst, (wu.created_at > NOW() - INTERVAL 30 DAY) AS fresh
            FROM workspace_users wu JOIN workspaces w ON w.id = wu.workspace_id WHERE wu.workspace_id = ? AND wu.user_id = ? AND wu.status = 'pending'");
        $st->execute([$id, $me['id']]); $inv = $st->fetch();
        if (!$inv) { flash('error', t('هذه الدعوة لم تعد موجودة.')); redirect(url('workspaces')); }
        if ($action === 'decline') {
            $pdo->prepare("DELETE FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'pending'")->execute([$id, $me['id']]);
            acc_perm_put($id, (int)$me['id'], []);
            $wsLog($id, 'invite.decline', (string)$me['email']);
            flash('success', t('رُفضت دعوة شركة %s.', $inv['name']));
            redirect(url('workspaces'));
        }
        if ($inv['wst'] === 'deleted') { flash('error', t('هذه الشركة لم تعد موجودة.')); redirect(url('workspaces')); }
        if (!(int)$inv['fresh']) { flash('error', t('انتهت صلاحية هذه الدعوة. اطلب دعوة جديدة.')); redirect(url('workspaces')); }
        if (!valid_role((string)$inv['role'], $id)) { flash('error', t('دور هذه الدعوة لم يعد موجودًا. اطلب دعوة جديدة.')); redirect(url('workspaces')); }
        if (!inv_ok($id, $me)) {
            $ok = inv_send($id, $me, (string)$inv['name']);
            flash($ok ? 'info' : 'error', $ok ? t('أرسلنا رابط التأكيد إلى %s. افتحه، ثم اقبل الدعوة.', (string)$me['email']) : t('هذه الدعوة تُقبل من رابطها. افتحه من بريدك، أو اطلبه ممن دعاك.'));
            redirect(url('workspaces'));
        }
        // الشرط داخل التحديث نفسه: دعوة سُحبت أو تغيّر دورها في اللحظة نفسها لا تُقبل
        $up = $pdo->prepare("UPDATE workspace_users SET status = 'active' WHERE workspace_id = ? AND user_id = ? AND status = 'pending' AND role = ?"); $up->execute([$id, $me['id'], $inv['role']]);
        if (!$up->rowCount()) { flash('error', t('هذه الدعوة لم تعد موجودة.')); redirect(url('workspaces')); }
        $wsLog($id, 'invite.accept', (string)$me['email']);
        setting_json_edit('ws_removed_' . $id, function (array $r) use ($me) { unset($r[(string)$me['id']]); return $r; });
        unset($_SESSION['inv_ok'][$id]); $_SESSION['ws'] = $id; unset($_SESSION['mcp_new_token'], $_SESSION['acc_before']); user_workspaces(true); // القائمة كانت مخزنة قبل الإضافة
        if ((int)$inv['invited_by'] > 0) with_lang((string)setting('ws_lang_' . $id, '') ?: lang(), function () use ($inv, $me) { try { crm_notify((int)$inv['invited_by'], null, 'team', ['قبل %s دعوتك وانضم إلى الشركة.', $me['name']]); } catch (Throwable $e) {} });
        flash('success', t('انضممت إلى شركة %s.', $inv['name']));
        redirect(url('dashboard'));
    }

    if ($action === 'leave') {
        $wn = $pdo->prepare("SELECT name FROM workspaces WHERE id = ? AND COALESCE(status, 'active') <> 'deleted'"); $wn->execute([$id]); $wName = (string)$wn->fetchColumn();
        $left = false;
        $pdo->beginTransaction();
        try {
            $ownN = owners_lock_count($id);
            $st = $pdo->prepare("SELECT role FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'active' FOR UPDATE");
            $st->execute([$id, $me['id']]);
            $role = $st->fetchColumn();
            if ($role === false || $wName === '') {
                flash('error', t('لست عضوًا في هذه الشركة، أو أُزيلت عضويتك منها.'));
            } elseif ($role === 'owner' && $ownN <= 1) {
                flash('error', t('أنت مالك الشركة الوحيد. عيّن مالكًا آخر أولًا، أو احذف الشركة.'));
            } else {
                $pdo->prepare("DELETE FROM workspace_users WHERE workspace_id = ? AND user_id = ?")->execute([$id, $me['id']]);
                $pdo->prepare('DELETE FROM workspace_invites WHERE workspace_id = ? AND created_by = ?')->execute([$id, $me['id']]); // دعواته وروابطه لا تبقى صالحة بعده
                if (function_exists('mcp_tokens_delete_user')) mcp_tokens_delete_user($id, (int)$me['id']); // رموزه الخارجية: لا تعود للعمل إن انضم من جديد
                $left = true; rt_clear($id, (int)$me['id']);
            }
            $pdo->commit();
        } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); $left = false; error_log('team.leave: ' . $ex->getMessage()); flash('error', t('تعذرت المغادرة، ولم يتغير شيء. حاول مرة أخرى.')); }
        if ($left) {
            setting_json_edit('acc_perm_' . $id, function (array $m) use ($me) { unset($m[$me['id']]); return $m; });
            $wsLog($id, 'team.leave', (string)$me['email']);
            $wsForget($id);
            flash('success', t('غادرت شركة %s.', $wName));
        }
        redirect(url('workspaces'));
    }

    if ($action === 'delete') {
        $st = $pdo->prepare("SELECT w.name FROM workspaces w JOIN workspace_users wu ON wu.workspace_id = w.id
            WHERE w.id = ? AND wu.user_id = ? AND wu.role = 'owner' AND wu.status = 'active' AND COALESCE(w.status, 'active') <> 'deleted'");
        $st->execute([$id, $me['id']]);
        $name = $st->fetchColumn();
        $pwq = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?'); $pwq->execute([$me['id']]);
        if ($name === false) {
            flash('error', t('حذف الشركة متاح لمالكها فقط.'));
        } elseif (trim((string)($_POST['confirm'] ?? '')) !== trim((string)$name)) {
            flash('error', t('لم تُحذف الشركة: اكتب اسمها مطابقًا تمامًا للتأكيد.'));
        } elseif (too_many_attempts($pdo)) {
            flash('error', t('محاولات كثيرة بكلمة مرور خاطئة. حاول بعد 15 دقيقة.'));
        } elseif (!password_verify((string)($_POST['current'] ?? ''), (string)$pwq->fetchColumn())) {
            record_failed_attempt($pdo);
            flash('error', t('لم تُحذف الشركة: كلمة المرور غير صحيحة.'));
        } else {
            $oq = $pdo->prepare("SELECT u.email FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = ? AND wu.status = 'active' AND wu.role = 'owner' AND wu.user_id <> ? LIMIT 10"); $oq->execute([$id, $me['id']]); $others = $oq->fetchAll(PDO::FETCH_COLUMN);
            require_once ROOT_DIR . '/app/ws_purge.php';
            try { ws_purge($id); } catch (Throwable $ex) { error_log('workspace.delete: ' . $ex->getMessage()); flash('error', t('تعذر حذف الشركة، ولم يتغير شيء. حاول مرة أخرى.')); redirect(url('workspaces')); }
            $wsLog($id, 'workspace.delete', (string)$name);
            foreach ($others as $to) $wsMail($id, (string)$to, function () use ($name, $me) { return [t('حُذفت شركة %s', $name), t('حذف %s شركة %s من المنصة، فلم يعد الوصول إليها متاحًا لأي عضو.', $me['name'], $name)]; });
            $wsForget($id);
            flash('success', t('حُذفت شركة «%s» من المنصة. المنشورات المنشورة والمجدولة في خدمة النشر باقية كما هي.', $name));
        }
        redirect(url('workspaces'));
    }
    redirect(url('workspaces'));
}

$list = user_workspaces(true);
$invites = pending_invites();
$cur = current_workspace();
// أعضاء كل شركة وربطها ودولتها: استعلام واحد لكل نوع بدل استعلام لكل بطاقة
$members = []; $owners = []; $linkedW = []; $downW = []; $rolesW = []; $ccW = []; $people = 0;
if ($list) {
    $in = implode(',', array_map(function ($w) { return (int)$w['id']; }, $list));
    foreach ($pdo->query("SELECT workspace_id, COUNT(*) n FROM workspace_users WHERE status = 'active' AND workspace_id IN ($in) GROUP BY workspace_id")->fetchAll() as $r) $members[(int)$r['workspace_id']] = (int)$r['n'];
    foreach ($pdo->query("SELECT workspace_id, COUNT(*) n FROM workspace_users WHERE status = 'active' AND role = 'owner' AND workspace_id IN ($in) GROUP BY workspace_id")->fetchAll() as $r) $owners[(int)$r['workspace_id']] = (int)$r['n'];
    $people = (int)$pdo->query("SELECT COUNT(DISTINCT user_id) FROM workspace_users WHERE status = 'active' AND workspace_id IN ($in)")->fetchColumn();
    foreach ($pdo->query("SELECT workspace_id, settings FROM connectors WHERE provider = 'zernio' AND workspace_id IN ($in)")->fetchAll() as $r) if (empty((json_decode((string)$r['settings'], true) ?: [])['disabled'])) $linkedW[(int)$r['workspace_id']] = true;
    // المتوقف من آخر حالة محفوظة لكل حساب، بلا طلب من خدمة النشر
    try { foreach ($pdo->query("SELECT h.workspace_id, COUNT(*) n FROM acc_health h JOIN (SELECT MAX(id) id FROM acc_health WHERE workspace_id IN ($in) GROUP BY workspace_id, acc_id) m ON m.id = h.id WHERE h.st = 0 GROUP BY h.workspace_id")->fetchAll() as $r) $downW[(int)$r['workspace_id']] = (int)$r['n']; } catch (Throwable $e) {} // الجدول يُنشأ مع أول فتح لصفحة الحسابات
    foreach ($pdo->query("SELECT * FROM workspace_roles WHERE workspace_id IN ($in)")->fetchAll() as $r) $rolesW[(int)$r['workspace_id']]['r' . $r['id']] = (string)$r['name'];
    foreach ($list as $w) { $ccW[(int)$w['id']] = strtoupper((string)setting('country_' . (int)$w['id'], '')); }
}
$xq = $pdo->prepare("SELECT w.id, w.name FROM workspace_users wu JOIN workspaces w ON w.id = wu.workspace_id WHERE wu.user_id = ? AND wu.status = 'pending' AND wu.created_at <= NOW() - INTERVAL 30 DAY AND COALESCE(w.status, 'active') <> 'deleted' ORDER BY w.name"); $xq->execute([$me['id']]); $expired = $xq->fetchAll();
$old = (array)($_SESSION['ws_add_old'] ?? []); $oldErr = $old ? (string)($_SESSION['ws_add_err'] ?? '') : ''; unset($_SESSION['ws_add_old'], $_SESSION['ws_add_err']);

render(t('شركاتي'), 'workspaces', function () use ($list, $invites, $expired, $cur, $members, $owners, $linkedW, $downW, $rolesW, $ccW, $people, $old, $oldErr) {
    $cs = countries(); $meU = current_user(); $isAdmin = is_admin(); $imp = !empty($_SESSION['impersonator']);
    $nOwn = count(array_filter($list, function ($w) { return $w['my_role'] === 'owner'; })); ?>
    <div class="ui-head">
      <div><h1><?= e(t('شركاتي')) ?></h1><p><?= e(t('انتقل بين شركاتك، وتابع فرقها وحالة ربطها، وأنشئ شركة جديدة.')) ?></p></div>
      <button type="button" class="btn-primary" data-wsx-new><?= ui_icon('plus', 'w-4 h-4') ?><?= e($isAdmin ? t('شركة جديدة') : t('طلب شركة جديدة')) ?></button>
    </div>
    <?php if ($list || $invites): ?>
    <div class="ui-kpis">
      <div class="ui-kpi"><b><?= count($list) ?></b><span><?= e(t('الشركات')) ?></span></div>
      <div class="ui-kpi"><b><?= $nOwn ?></b><span><?= e(t('تملكها')) ?></span></div>
      <div class="ui-kpi"><b><?= $people ?></b><span><?= e(t('أشخاص في فرقك')) ?></span></div>
      <div class="ui-kpi"><b><?= count($invites) ?></b><span><?= e(t('دعوات معلّقة')) ?></span></div>
    </div>
    <?php endif; ?>
    <?php // دعوة برابط فتحها قبل إنشاء حسابه ولم يجب عنها بعد
      $pend = null; if (!empty($_SESSION['invite_token'])) { $ps = db()->prepare("SELECT i.token, i.role, i.email, i.workspace_id, w.name, u.name AS by_name FROM workspace_invites i JOIN workspaces w ON w.id = i.workspace_id AND COALESCE(w.status, 'active') = 'active' LEFT JOIN users u ON u.id = i.created_by WHERE i.token = ? AND i.expires_at > NOW()"); $ps->execute([(string)$_SESSION['invite_token']]); $pend = $ps->fetch() ?: null;
        if ($pend && ((string)$pend['email'] !== '' && strtolower((string)$pend['email']) !== strtolower((string)current_user()['email']) || in_array((int)$pend['workspace_id'], array_map('intval', array_merge(array_column($list, 'id'), array_column($invites, 'id'))), true))) $pend = null; }
      if ($pend): ?>
      <section class="wsx-inv"><div class="flex flex-wrap items-center gap-3 rounded-xl bg-white border border-amber-100 p-3"><div class="flex-1 min-w-[200px] text-sm text-ink-800"><?= e(t('دعاك %s للانضمام إلى شركة %s بدور: %s', $pend['by_name'] ?: t('أحد الأعضاء'), $pend['name'], role_label($pend['role'], (int)$pend['workspace_id']))) ?></div><a class="btn-primary" href="<?= e(url('invite', ['t' => $pend['token']])) ?>"><?= e(t('عرض الدعوة والانضمام')) ?></a></div></section>
    <?php endif; ?>
    <?php if ($invites || $expired): ?>
      <section class="wsx-inv" aria-labelledby="wsx-inv-h">
        <h2 id="wsx-inv-h" class="font-bold text-ink-900 mb-3"><?= e(t('دعوات بانتظار ردّك')) ?></h2>
        <div class="space-y-2">
        <?php foreach ($invites as $inv): ?>
          <div class="flex flex-wrap items-center gap-3 rounded-xl bg-white border border-amber-100 p-3">
            <div class="flex-1 min-w-[200px] text-sm text-ink-800"><?= e(t('دعاك %s للانضمام إلى شركة %s بدور: %s', $inv['invited_by_name'] ?: t('أحد الأعضاء'), $inv['name'], role_label($inv['role'], (int)$inv['id']))) ?></div>
            <?php if (!$imp): ?>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="accept"><input type="hidden" name="id" value="<?= (int)$inv['id'] ?>">
              <button class="btn-primary" aria-label="<?= e(t('قبول دعوة %s', $inv['name'])) ?>"><?= e(t('قبول')) ?></button></form>
            <form method="post" data-confirm="<?= e(t('هل ترفض دعوة شركة %s؟', $inv['name'])) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="decline"><input type="hidden" name="id" value="<?= (int)$inv['id'] ?>">
              <button class="btn-ghost" aria-label="<?= e(t('رفض دعوة %s', $inv['name'])) ?>"><?= e(t('رفض')) ?></button></form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
        <?php foreach ($expired as $inv): ?>
          <div class="flex flex-wrap items-center gap-3 rounded-xl bg-white border border-ink-200 p-3">
            <div class="flex-1 min-w-[200px] text-sm text-ink-600"><?= e(t('انتهت صلاحية دعوة شركة %s. اطلب من مالكها دعوة جديدة.', $inv['name'])) ?></div>
            <?php if (!$imp): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="decline"><input type="hidden" name="id" value="<?= (int)$inv['id'] ?>"><button class="btn-ghost"><?= e(t('إخفاء')) ?></button></form><?php endif; ?>
          </div>
        <?php endforeach; ?>
        </div>
      </section>
    <?php endif; ?>

    <?php if (!$list): ?>
      <div class="ds-state card p-10 text-center">
        <span class="inline-grid place-items-center w-12 h-12 rounded-2xl bg-brand-50 text-brand-700 mb-3"><?= ui_icon('building', 'w-6 h-6') ?></span>
        <h2 class="font-bold text-lg text-ink-900 mb-1"><?= e(t('ليست لديك شركات بعد')) ?></h2>
        <p class="text-sm text-ink-500"><?= e(t('أنشئ شركة جديدة، أو اطلب من مالك شركة أن يرسل إليك دعوة.')) ?></p>
        <button type="button" class="btn-primary mt-4" data-wsx-new><?= ui_icon('plus', 'w-4 h-4') ?><?= e($isAdmin ? t('شركة جديدة') : t('طلب شركة جديدة')) ?></button>
      </div>
    <?php else: ?>
      <?php if (count($list) > 1): ?><div class="wsx-tools mb-4"><label class="wsx-q"><?= ui_icon('search', 'w-4 h-4') ?><span class="sr-only"><?= e(t('ابحث عن شركة…')) ?></span><input type="search" id="ws-q" placeholder="<?= e(t('ابحث عن شركة…')) ?>"></label>
        <div class="wsx-seg" id="ws-seg" role="group" aria-label="<?= e(t('تصفية الشركات')) ?>"><button type="button" class="on" aria-pressed="true" data-f=""><?= e(t('الكل')) ?></button><button type="button" aria-pressed="false" data-f="owner"><?= e(t('أملكها')) ?></button><button type="button" aria-pressed="false" data-f="member"><?= e(t('عضو فيها')) ?></button></div></div><?php endif; ?>
      <div class="wsx-grid" id="ws-list">
      <?php foreach ($list as $w): $wid = (int)$w['id']; $isCur = $cur && (int)$cur['id'] === $wid; $owner = $w['my_role'] === 'owner';
          $cc = $ccW[$wid] ?? ''; $linked = $linkedW[$wid] ?? false; $n = $members[$wid] ?? 1; $rl = $rolesW[$wid][$w['my_role']] ?? ($owner ? t('صاحب الشركة') : t('دور محذوف')); $down = $linked ? ($downW[$wid] ?? 0) : 0;
          $gate = ws_access_state($w); $gated = !$gate['ok'];
          $stChip = ['pending_review' => ['bg-amber-100 text-amber-800', t('قيد المراجعة')], 'rejected' => ['bg-red-100 text-red-700', t('مرفوضة')], 'suspended' => ['bg-red-100 text-red-700', t('موقوفة')], 'expired' => ['bg-orange-100 text-orange-800', t('اشتراك منتهي')], 'pending_payment' => ['bg-indigo-100 text-indigo-800', t('بانتظار الدفع')]][$gate['reason']] ?? null; ?>
        <article class="ws wsx-card <?= $isCur ? 'cur' : '' ?>" data-q="<?= e(mb_strtolower($w['name'])) ?>" data-r="<?= $owner ? 'owner' : 'member' ?>" aria-label="<?= e($w['name']) ?>">
          <div class="flex items-start gap-3">
            <span class="relative w-12 h-12 shrink-0 rounded-2xl <?= $gated ? 'bg-ink-100 text-ink-600' : 'bg-brand-50 text-brand-700' ?> text-lg font-bold flex items-center justify-center" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($w['name'], 0, 1))) ?>
              <?php if ($cc !== '' && function_exists('tnd_flag_svg')): ?><span class="wsx-fl"><?= tnd_flag_svg($cc, 'wsx-fls') ?></span><?php endif; ?></span>
            <div class="min-w-0 flex-1">
              <h2 class="font-bold text-ink-900 truncate" title="<?= e($w['name']) ?>"><?= e($w['name']) ?></h2>
              <div class="flex flex-wrap gap-1 mt-1 text-xs">
                <?php if ($isCur): ?><span class="rounded-full bg-brand-600 text-[#fff] px-2 py-0.5"><?= e(t('المفتوحة الآن')) ?></span><?php endif; ?>
                <?php if ($stChip): ?><span class="rounded-full <?= $stChip[0] ?> px-2 py-0.5"><?= e($stChip[1]) ?></span><?php endif; ?>
                <span class="rounded-full bg-ink-100 text-ink-700 px-2 py-0.5"><?= e($rl) ?></span>
              </div>
            </div>
          </div>
          <dl class="grid grid-cols-2 gap-2 mt-4 text-xs">
            <div class="rounded-xl bg-ink-50 px-3 py-2"><dt class="text-ink-500"><?= e(t('الفريق')) ?></dt><dd class="font-bold text-ink-900"><?= e($n === 1 ? t('عضو واحد') : ($n === 2 ? t('عضوان') : t($n <= 10 ? '%s أعضاء' : '%s عضوًا', $n))) ?></dd></div>
            <div class="rounded-xl bg-ink-50 px-3 py-2"><dt class="text-ink-500"><?= e(t('خدمة النشر')) ?></dt><dd class="font-bold <?= !$linked ? 'text-red-700' : ($down ? 'text-amber-700' : 'text-lime-700') ?>"><?= e(!$linked ? t('غير مربوطة') : ($down === 0 ? t('مربوطة') : ($down === 1 ? t('مربوطة، حساب متوقف') : ($down === 2 ? t('مربوطة، حسابان متوقفان') : t($down <= 10 ? 'مربوطة، %s حسابات متوقفة' : 'مربوطة، %s حسابًا متوقفًا', $down))))) ?></dd></div>
          </dl>
          <div class="flex flex-wrap items-center gap-2 mt-auto pt-4">
            <?php if ($gated): ?>
              <a class="btn-ghost" href="<?= e(url('ws_status', ['id' => $wid])) ?>"><?= e(t('متابعة الحالة')) ?></a>
            <?php elseif (!$isCur): ?>
              <form method="post" action="<?= e(url('switch')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $wid ?>">
                <button class="btn-primary" aria-label="<?= e(t('فتح شركة %s', $w['name'])) ?>"><?= e(t('فتح')) ?></button></form>
            <?php else: ?>
              <?php if (can('settings.manage')): ?><a class="btn-ghost" href="<?= e(url('settings')) ?>"><?= e(t('الإعدادات')) ?></a><?php else: ?><a class="btn-ghost" href="<?= e(url('dashboard')) ?>"><?= e(t('لوحة التحكم')) ?></a><?php endif; ?>
              <?php if (!$linked && can('integrations.manage')): ?><a class="btn-primary" href="<?= e(url('connectors')) ?>"><?= e(t('ربط خدمة النشر')) ?></a><?php endif; ?>
            <?php endif; ?>
            <?php if (!$imp): ?><details class="relative ms-auto" data-dropdown><summary class="btn-ghost cursor-pointer" aria-label="<?= e(t('إجراءات أخرى لشركة %s', $w['name'])) ?>">⋯</summary><div class="menu end-0 mt-2 !w-56 p-2">
              <?php $sole = $owner && ($owners[$wid] ?? 1) <= 1; // المالك الوحيد لا يغادر: يظهر له السبب مباشرة بلا تأكيد لا يؤدي إلى شيء ?><form method="post"<?php if (!$sole): ?> data-confirm="<?= e(t('هل تغادر شركة %s؟ ستفقد الوصول إليها، وتتوقف رموز الربط التي أنشأتها فيها.', $w['name'])) ?>"<?php else: ?> title="<?= e(t('أنت مالك الشركة الوحيد. عيّن مالكًا آخر أولًا، أو احذف الشركة.')) ?>"<?php endif; ?>><?= csrf_field() ?><input type="hidden" name="action" value="leave"><input type="hidden" name="id" value="<?= $wid ?>">
                <button class="menu-item w-full text-start" aria-label="<?= e(t('مغادرة شركة %s', $w['name'])) ?>"><?= e(t('مغادرة')) ?></button></form>
              <?php if ($owner): ?><button type="button" class="menu-item w-full text-start text-red-700" data-ws-del="<?= $wid ?>" data-name="<?= e(trim($w['name'])) ?>" aria-label="<?= e(t('حذف شركة %s', $w['name'])) ?>"><?= e(t('حذف')) ?></button><?php endif; ?></div></details><?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
      </div>
      <p id="ws-none" class="ds-state card p-8 text-center text-sm text-ink-500 mt-4" role="status" hidden><?= e(t('لا توجد شركة تطابق البحث.')) ?></p>
    <?php endif; ?>

    <dialog id="wsd-dlg" class="wsx-dlg" aria-labelledby="wsd-h"><form method="post" class="p-6 space-y-3">
      <button type="button" class="wsx-x" data-x aria-label="<?= e(t('إغلاق')) ?>">✕</button>
      <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="">
      <h2 id="wsd-h" class="font-bold text-ink-900"><?= e(t('حذف الشركة')) ?></h2>
      <p class="text-sm text-ink-600"><?= e(t('تُغلق الشركة ويفقد كل الفريق الوصول إليها، وتتوقف تكاملاتها وروابط دعوتها ورموز ربطها، وتبقى بياناتها محفوظة لدى المنصة. المنشورات المجدولة في خدمة النشر لا تتوقف: أوقفها أولًا إن لم تعد تريدها.')) ?></p>
      <label class="block"><span class="label"><?= e(t('اكتب اسم الشركة للتأكيد')) ?>: <b data-n></b></span><input name="confirm" class="input !mt-0" autocomplete="off" required></label>
      <label class="block"><span class="label"><?= e(t('كلمة مرور حسابك')) ?></span><input name="current" type="password" class="input !mt-0" autocomplete="current-password" required></label>
      <button class="w-full rounded-xl bg-red-600 hover:bg-red-700 text-[#fff] font-medium min-h-[44px] disabled:opacity-40 disabled:cursor-not-allowed" disabled><?= e(t('حذف الشركة')) ?></button>
    </form></dialog>

    <dialog id="wsx-dlg" class="wsx-dlg" aria-labelledby="wsx-h"><form method="post" class="p-6 space-y-3">
      <button type="button" class="wsx-x" data-x aria-label="<?= e(t('إغلاق')) ?>">✕</button>
      <?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="tz" data-tz>
      <h2 id="wsx-h" class="font-bold text-ink-900"><?= e($isAdmin ? t('شركة جديدة') : t('طلب شركة جديدة')) ?></h2>
      <?php if (!$isAdmin): ?><p class="text-xs text-ink-500"><?= e(t('تراجع إدارة المنصة الطلب قبل تفعيله، ونجمع أقل قدر ممكن من البيانات.')) ?></p><?php endif; ?>
      <?php if ($oldErr !== ''): // الرسالة العامة تختفي خلف النافذة ?><p class="text-sm rounded-xl bg-red-50 text-red-700 px-3 py-2" role="alert"><?= e($oldErr) ?></p><?php endif; ?>
      <label class="block"><span class="label"><?= e(t('اسم الشركة')) ?></span><input name="name" value="<?= e($old['name'] ?? '') ?>" required minlength="2" maxlength="120" class="input !mt-0"></label>
      <?php if (!$isAdmin): ?>
      <label class="block"><span class="label"><?= e(t('اسم المسؤول')) ?></span><input name="admin_name" value="<?= e($old['admin_name'] ?? $meU['name'] ?? '') ?>" maxlength="120" class="input !mt-0" autocomplete="name"></label>
      <label class="block"><span class="label"><?= e(t('بريد التواصل')) ?></span><input name="email" type="email" required value="<?= e($old['email'] ?? $meU['email'] ?? '') ?>" maxlength="160" class="input !mt-0" dir="ltr" autocomplete="email"></label>
      <label class="block"><span class="label"><?= e(t('رقم واتساب أو هاتف (اختياري)')) ?></span><input name="contact" type="tel" value="<?= e($old['contact'] ?? '') ?>" maxlength="120" class="input !mt-0" dir="ltr" placeholder="+966…" autocomplete="tel"></label>
      <?php endif; ?>
      <label class="block"><span class="label"><?= e(t('الدولة')) ?></span>
        <select name="country" class="input !mt-0" <?= $isAdmin ? '' : 'required' ?>>
          <option value=""><?= e(t('اختر الدولة')) ?></option>
          <?php foreach ($cs as $code => $cData): ?><option value="<?= e($code) ?>" data-tz="<?= e(implode(' ', cx_zones((string)$code))) ?>" <?= ($old['country'] ?? '') === $code ? 'selected' : '' ?>><?= e(lang() === 'en' ? ($cData['en'] ?? $code) : ($cData['ar'] ?? $cData['en'] ?? $code)) ?></option><?php endforeach; ?>
        </select><span class="text-xs text-ink-500" id="wsx-tz" role="status" data-l="<?= e(t('المنطقة الزمنية: %s. يمكن تغييرها لاحقًا من الإعدادات.')) ?>" hidden></span></label>
      <?php if (!$isAdmin): ?><label class="block"><span class="label"><?= e(t('نوع النشاط')) ?></span><input name="biz_type" value="<?= e($old['biz_type'] ?? '') ?>" maxlength="120" class="input !mt-0" placeholder="<?= e(t('مثال: تجارة تجزئة، عقارات، خدمات…')) ?>"></label><?php endif; ?>
      <button class="btn-primary w-full"><?= e($isAdmin ? t('إنشاء') : t('إرسال الطلب')) ?></button>
    </form></dialog>
    <script>
    (function () {
      var $ = function (i) { return document.getElementById(i); }, q = $('ws-q'), seg = $('ws-seg'), none = $('ws-none'), f = '';
      document.querySelectorAll('input[data-tz]').forEach(function (i) { try { i.value = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) {} });
      (function () { // المنطقة التي ستُحفظ تظهر قبل الإرسال
        var c = document.querySelector('#wsx-dlg [name=country]'), o = $('wsx-tz'), b = document.querySelector('#wsx-dlg [data-tz][name=tz]'); if (!c || !o) return;
        function show() { var z = (c.selectedOptions[0] && c.selectedOptions[0].dataset.tz || '').split(' ').filter(Boolean), v = z.length ? (z.indexOf(b.value) > -1 ? b.value : z[0]) : ''; o.hidden = !v; o.textContent = v ? o.dataset.l.replace('%s', '\u2066' + v + '\u2069') : ''; }
        c.addEventListener('change', show); show();
      })();
      function nz(s) { return String(s).toLowerCase().replace(/[\u064B-\u0652\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').trim(); }
      function run() { var s = q ? nz(q.value) : '', n = 0; document.querySelectorAll('.ws').forEach(function (c) { var ok = (!s || nz(c.dataset.q).indexOf(s) > -1) && (!f || c.dataset.r === f); c.style.display = ok ? '' : 'none'; if (ok) n++; }); if (none) none.hidden = n > 0; }
      if (q) q.addEventListener('input', run);
      if (seg) seg.addEventListener('click', function (e) { var b = e.target.closest('[data-f]'); if (!b) return; f = b.dataset.f; seg.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x === b); x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); run(); });
      var dl = $('wsx-dlg'), dd = $('wsd-dlg');
      [dl, dd].forEach(function (d) { d.querySelector('[data-x]').addEventListener('click', function () { d.close(); }); d.addEventListener('mousedown', function (e) { if (e.target === d) d.close(); }); });
      function openNew() { dl.showModal(); dl.querySelector('[name=name]').focus(); }
      document.querySelectorAll('[data-wsx-new]').forEach(function (b) { b.addEventListener('click', openNew); });
      var u = new URL(location.href); if (u.searchParams.has('new')) { u.searchParams.delete('new'); history.replaceState(null, '', u); openNew(); }
      var df = dd.querySelector('form'), ci = df.elements.confirm, cp = df.elements.current, cb = df.querySelector('button:not([type])'), nm = '';
      function chk() { cb.disabled = ci.value.trim() !== nm || !cp.value; } ci.addEventListener('input', chk); cp.addEventListener('input', chk);
      document.querySelectorAll('[data-ws-del]').forEach(function (b) { b.addEventListener('click', function () { df.reset(); nm = b.dataset.name; df.elements.id.value = b.dataset.wsDel; dd.querySelector('[data-n]').textContent = nm; chk(); dd.showModal(); ci.focus(); }); });
    })();
    </script>
    <?php
}, ['hideTitle' => true]);
