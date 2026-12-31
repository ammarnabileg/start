<?php
/** إدارة المنصة: الشركات والطلبات والاشتراكات (لمدير النظام) */
admin_only();
$pdo = db();
$me = current_user();
$subLabels = ['none' => t('بلا اشتراك'), 'pending_payment' => t('بانتظار الدفع'), 'trialing' => t('تجريبي'), 'active' => t('نشط'), 'past_due' => t('متأخر السداد'), 'canceled' => t('ملغي'), 'expired' => t('منتهي')];
$tabKeys = ['requests', 'active', 'idle', 'suspended', 'rejected', 'all'];
$q = in_str($_GET, 'q', 120);
$tab = in_str($_GET, 'tab', 12); if (!in_array($tab, $tabKeys, true)) $tab = $q !== '' ? 'all' : 'requests';

/** بصمة حالة الشركة: القرار المبني على صفحة قديمة يُرفض بدل أن يمحو قرار مدير آخر */
$ver = function (array $w): string { return substr(md5(implode('|', array_map(function ($k) use ($w) { return (string)($w[$k] ?? ''); }, ['approval_status', 'status', 'sub_status', 'sub_start', 'sub_end', 'plan', 'payment_verified', 'admin_override', 'name']))), 0, 12); };

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)in_str($_POST, 'id', 12);
    $action = in_str($_POST, 'action', 20);
    $back = url('admin_workspaces', array_filter(['tab' => $tab, 'q' => $q, 'n' => (int)in_str($_GET, 'n', 9) ?: null]));
    /** يسجّل القرار في ws_approvals، داخل معاملة القرار نفسه */
    $twin = function (string $name, int $skip) use ($pdo): string { // اسم مستعمل: يُحفظ مع تنبيه، فقد تتشابه أسماء شركات مختلفة
        $st = $pdo->prepare("SELECT id FROM workspaces WHERE name = ? AND id <> ? AND COALESCE(status, 'active') <> 'deleted' ORDER BY id LIMIT 3"); $st->execute([$name, $skip]); $l = array_map('ws_request_no', $st->fetchAll(PDO::FETCH_COLUMN));
        return $l ? t('تنبيه: الاسم نفسه مستعمل في %s.', implode(is_rtl() ? '، ' : ', ', $l)) : ''; };
    $log = function (int $wid, string $action, ?string $old, ?string $new, string $reason = '') use ($pdo, $me) {
        $pdo->prepare('INSERT INTO ws_approvals (workspace_id, admin_id, action, old_state, new_state, reason) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$wid, $me['id'], $action, $old === null ? null : mb_substr($old, 0, 60), $new === null ? null : mb_substr($new, 0, 60), mb_substr($reason, 0, 400)]);
        $pdo->prepare('INSERT INTO activity_log (user_id, workspace_id, action, details) VALUES (?, ?, ?, ?)')->execute([$me['id'], $wid, 'admin.ws_' . $action, mb_substr('#' . $wid . ($reason !== '' ? ($action === 'enter' ? ' · ' : ' - ') . $reason : ''), 0, 500)]);
    };
    $userByMail = function (string $mail) use ($pdo): ?array { $st = $pdo->prepare("SELECT id, name, email FROM users WHERE email = ? AND COALESCE(status, 'active') = 'active'"); $st->execute([strtolower($mail)]); return $st->fetch() ?: null; };

    if ($action === 'create') {
        $name = in_str($_POST, 'name', 120); $mail = in_str($_POST, 'owner', 190);
        $owner = $mail === '' ? $me : $userByMail($mail);
        if ($ne = name_error('name', 120, t('اكتب اسم الشركة.'))) flash('error', $ne);
        elseif (!$owner) flash('error', t('لا يوجد حساب نشط بهذا البريد. أنشئ الحساب أولًا من صفحة المستخدمين.'));
        else {
            $pdo->beginTransaction();
            try {
                $pdo->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_by, reviewed_at) VALUES (?, ?, 'approved', 'active', ?, NOW())")->execute([$name, $me['id'], $me['id']]);
                $nid = (int)$pdo->lastInsertId();
                $pdo->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")->execute([$nid, $owner['id']]);
                $log($nid, 'admin_create', null, 'approved', (string)$owner['email']);
                $pdo->commit();
                flash('success', t('أُنشئت شركة «%s» واعتُمدت.', $name)); if ($tw = $twin($name, $nid)) flash('info', $tw);
                $back = url('admin_workspaces', ['tab' => 'active', 'q' => ws_request_no($nid)]);
            } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log('admin ws create: ' . $ex->getMessage()); flash('error', t('تعذّر إنشاء الشركة، ولم يتغير شيء. حاول مرة أخرى.')); }
        }
        redirect($back);
    }

    if ($action === 'delete' && ($ae = admin_password_error())) { flash('error', $ae); redirect($back); }
    $mail = null; $go = null; $msg = null; $err = null;
    $pdo->beginTransaction(); // القرار وسجله معًا، والصف محجوز حتى ينتهي
    try {
        $st = $pdo->prepare('SELECT * FROM workspaces WHERE id = ? FOR UPDATE'); $st->execute([$id]); $w = $st->fetch();
        $ap = (string)($w['approval_status'] ?? ''); $live = $w ? (string)($w['status'] ?: 'active') : '';
        if (!$w || $live === 'deleted') $err = t('هذه الشركة لم تعد موجودة.');
        elseif (in_array($action, ['approve', 'reject', 'suspend', 'activate', 'billing', 'extend', 'delete', 'rename', 'owner', 'apify_cap'], true) && in_str($_POST, 'ver', 12) !== $ver($w)) $err = t('تغيّرت بيانات هذه الشركة بعد فتح الصفحة. راجع حالتها ثم أعد المحاولة، ولم يُحفظ شيء.');
        else switch ($action) {
            case 'approve':
                if (!in_array($ap, ['pending_review', 'rejected'], true)) { $err = t('هذه الشركة معتمدة من قبل.'); break; }
                // الموافقة الإدارية فقط. التفعيل التجاري خطوة منفصلة (الدفع)
                $pdo->prepare("UPDATE workspaces SET approval_status = 'approved', reviewed_by = ?, reviewed_at = NOW(), reject_reason = NULL,
                    sub_status = CASE WHEN sub_status IN ('canceled','expired') OR COALESCE(sub_status, '') = '' THEN 'pending_payment' ELSE sub_status END WHERE id = ?")->execute([$me['id'], $id]);
                $log($id, 'approve', $ap, 'approved', in_str($_POST, 'note', 400));
                $st->execute([$id]); $ok = ws_access_state((array)$st->fetch())['ok'];
                $msg = $ok ? t('اعتُمدت الشركة، ويمكن لفريقها البدء.') : t('اعتُمدت الشركة. فعّل الاشتراك بعد تأكيد الدفع حتى يبدأ فريقها.');
                $mail = ['اعتُمد طلب شركة %s', [['راجعنا طلب شركة %s واعتمدناه.', $w['name']], $ok ? 'يمكنك الآن فتح الشركة والبدء.' : 'الخطوة التالية: تفعيل الاشتراك بعد تأكيد الدفع.']];
                break;
            case 'reject':
                $reason = in_str($_POST, 'reason', 400);
                if ($ap !== 'pending_review') { $err = t('هذا الطلب روجع من قبل. لإيقاف شركة معتمدة استخدم «إيقاف».'); break; }
                if ($reason === '') { $err = t('اكتب سبب الرفض.'); break; }
                $pdo->prepare("UPDATE workspaces SET approval_status = 'rejected', reviewed_by = ?, reviewed_at = NOW(), reject_reason = ? WHERE id = ?")->execute([$me['id'], $reason, $id]);
                $log($id, 'reject', $ap, 'rejected', $reason);
                $msg = t('رُفض الطلب، وسيصل السبب إلى صاحبه.');
                $mail = ['نتيجة مراجعة طلب شركة %s', [['راجعنا طلب شركة %s، ولم نتمكن من اعتماده.', $w['name']], ['السبب: %s', $reason]]];
                break;
            case 'suspend':
            case 'activate':
                $new = $action === 'suspend' ? 'suspended' : 'active'; $reason = in_str($_POST, 'reason', 400);
                if ($live === $new) { $err = t('الشركة في هذه الحالة من قبل.'); break; }
                if ($action === 'suspend' && $reason === '') { $err = t('اكتب سبب الإيقاف.'); break; }
                $pdo->prepare('UPDATE workspaces SET status = ? WHERE id = ?')->execute([$new, $id]);
                $log($id, $action, $live, $new, $reason);
                $msg = $action === 'suspend' ? t('أُوقفت الشركة، وتوقف وصول فريقها فورًا.') : t('عادت الشركة إلى العمل.');
                $mail = $action === 'suspend' ? ['إيقاف شركة %s', [['أوقفت إدارة المنصة شركة %s، وتوقف وصول فريقها. بياناتكم محفوظة.', $w['name']], ['السبب: %s', $reason]]] : ['عودة شركة %s إلى العمل', [['أعادت إدارة المنصة تشغيل شركة %s.', $w['name']]]];
                break;
            case 'billing':
                $sub = in_str($_POST, 'sub_status', 20); $start = in_date($_POST, 'sub_start'); $end = in_date($_POST, 'sub_end'); $plan = in_str($_POST, 'plan', 40);
                if ($ap !== 'approved') { $err = t('اعتمد الشركة قبل تعديل اشتراكها.'); break; }
                if (!isset($subLabels[$sub])) { $err = t('اختر حالة اشتراك صحيحة.'); break; }
                if ((in_str($_POST, 'sub_start', 10) !== '' && !$start) || (in_str($_POST, 'sub_end', 10) !== '' && !$end)) { $err = t('التاريخ غير صحيح.'); break; }
                if ($start && $end && $end < $start) { $err = t('تاريخ النهاية يسبق تاريخ البداية.'); break; }
                $pay = !empty($_POST['payment_verified']) ? 1 : 0; $ovr = !empty($_POST['admin_override']) ? 1 : 0;
                $pdo->prepare('UPDATE workspaces SET plan = ?, sub_status = ?, sub_start = ?, sub_end = ?, payment_verified = ?, admin_override = ? WHERE id = ?')->execute([$plan, $sub, $start, $end, $pay, $ovr, $id]);
                $log($id, 'billing', $w['sub_status'] ?? '', $sub . ($end ? ' → ' . $end : '') . ($ovr ? ' + override' : '') . ($pay ? ' + paid' : ''), $plan);
                if (!empty($_POST['tell'])) $mail = ['تحديث اشتراك شركة %s', array_merge([['حدّثت إدارة المنصة اشتراك شركة %s.', $w['name']], [['none' => 'الحالة: بلا اشتراك', 'pending_payment' => 'الحالة: بانتظار الدفع', 'trialing' => 'الحالة: تجريبي', 'active' => 'الحالة: نشط', 'past_due' => 'الحالة: متأخر السداد', 'canceled' => 'الحالة: ملغي', 'expired' => 'الحالة: منتهي'][$sub]]], $end ? [['ينتهي في %s.', adm_day($end)]] : [])];
                $msg = t('حُفظت بيانات الاشتراك.');
                if (!in_array($sub, ['canceled', 'expired', 'pending_payment'], true) && $end && $end < platform_today() && !$ovr) $msg .= ' ' . t('تنبيه: تاريخ النهاية مضى، فلن يتمكن الفريق من الدخول.');
                break;
            case 'extend':
                $days = (int)in_str($_POST, 'days', 5);
                if ($ap !== 'approved') { $err = t('اعتمد الشركة قبل تعديل اشتراكها.'); break; }
                if ($days < 1 || $days > 3650) { $err = t('اكتب عدد أيام بين 1 و3650.'); break; }
                if (!$w['sub_end'] && !in_array((string)$w['sub_status'], ['expired', 'canceled', 'pending_payment'], true)) { $err = t('اشتراك هذه الشركة بلا تاريخ نهاية، فلا حاجة إلى تمديده.'); break; }
                $td = platform_today(); $base = ($w['sub_end'] && $w['sub_end'] >= $td) ? $w['sub_end'] : $td;
                $newEnd = date('Y-m-d', strtotime($base . ' +' . $days . ' days'));
                $pdo->prepare("UPDATE workspaces SET sub_end = ?, sub_status = CASE WHEN sub_status IN ('expired','canceled','pending_payment') THEN 'active' ELSE sub_status END WHERE id = ?")->execute([$newEnd, $id]);
                $log($id, 'extend', (string)($w['sub_end'] ?? ''), $newEnd, t('%s يوم', '+' . $days));
                $msg = t('مُدّد الاشتراك حتى %s.', adm_day($newEnd));
                $st->execute([$id]); $now = (array)$st->fetch(); if ($now['sub_status'] !== 'active') $msg .= ' ' . t('حالته ما زالت: %s. غيّرها من «الاشتراك والدفع» إن لزم.', $subLabels[$now['sub_status']] ?? t('بلا اشتراك'));
                if ($live !== 'active') $msg .= ' ' . t('الشركة موقوفة، فلن يدخل فريقها حتى تعيد تشغيلها.');
                if (!empty($_POST['tell'])) $mail = ['تحديث اشتراك شركة %s', [['مددت إدارة المنصة اشتراك شركة %s.', $w['name']], ['ينتهي في %s.', adm_day($newEnd)]]];
                break;
            case 'apify_cap':
                $cap = vxl_digits(in_str($_POST, 'cap', 20)); if (!ctype_digit($cap) || strlen($cap) > 7 || (int)$cap > 1000000) { $err = t('اكتب حد البحث رقمًا بين 0 و1000000.'); break; } $cap = (int)$cap;
                $old = function_exists('apify_cap') ? apify_cap($id) : 0; if (in_str($_POST, 'was', 9) !== (string)$old) { $err = t('تغيّرت بيانات هذه الشركة بعد فتح الصفحة. راجع حالتها ثم أعد المحاولة، ولم يُحفظ شيء.'); break; } save_setting('apify_cap_' . $id, (string)$cap);
                $log($id, 'apify_cap', (string)$old, (string)$cap); $msg = t('حُفظ حد عمليات البحث الشهري: %s.', $cap);
                break;
            case 'enter':
                $reason = in_str($_POST, 'reason', 200);
                if ($ap !== 'approved') { $err = t('لا يمكن دخول شركة لم تُعتمد بعد.'); break; }
                if ($reason === '') { $err = t('اكتب سبب الدخول. يُحفظ في سجل النشاط.'); break; }
                $log($id, 'enter', null, null, $reason);
                $go = true; // دخول مؤقت للدعم: وصول من الجلسة فقط لمدة ساعتين، دون أن يتحول إلى ملكية
                break;
            case 'rename':
                $name = in_str($_POST, 'new_name', 120);
                if ($err = name_error('new_name', 120, t('اكتب اسم الشركة.'))) break;
                if ($name === $w['name']) { $err = t('الاسم لم يتغير.'); break; }
                $pdo->prepare('UPDATE workspaces SET name = ? WHERE id = ?')->execute([$name, $id]);
                $log($id, 'rename', $w['name'], $name); $msg = trim(t('أصبح اسم الشركة «%s».', $name) . ' ' . $twin($name, $id));
                break;
            case 'owner':
                $u = $userByMail(in_str($_POST, 'owner', 190));
                if (!$u) { $err = t('لا يوجد حساب نشط بهذا البريد. أنشئ الحساب أولًا من صفحة المستخدمين.'); break; }
                $was = $pdo->prepare("SELECT role FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'active'"); $was->execute([$id, $u['id']]); $was = $was->fetchColumn();
                if ($was === 'owner') { $err = t('هذا الحساب مالك للشركة من قبل.'); break; }
                $pdo->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active') ON DUPLICATE KEY UPDATE role = 'owner', status = 'active'")->execute([$id, $u['id']]);
                $log($id, 'owner', $was === false ? null : (string)$was, 'owner', (string)$u['email']);
                $msg = t('أصبح %s مالكًا للشركة، مع بقاء المالكين الحاليين.', $u['name']);
                $mail = ['مالك جديد لشركة %s', [['أضافت إدارة المنصة %s مالكًا لشركة %s.', $u['email'], $w['name']]]];
                break;
            case 'delete':
                if (in_str($_POST, 'confirm', 200) !== trim((string)$w['name'])) { $err = t('للحذف اكتب اسم الشركة كما هو تمامًا.'); break; }
                require_once ROOT_DIR . '/app/ws_purge.php';
                $log($id, 'delete', $live, 'deleted', (string)$w['name']);
                ws_purge($id); $msg = t('حُذفت شركة «%s». بياناتها محفوظة، ولم يعد لأحد وصول إليها.', $w['name']);
                break;
            default: $err = t('إجراء غير معروف.');
        }
        if ($err) $pdo->rollBack(); else $pdo->commit();
    } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log('admin ws ' . $action . ': ' . $ex->getMessage()); $err = t('تعذّر تنفيذ الإجراء، ولم يتغير شيء. حاول مرة أخرى.'); $mail = $go = null; }
    if ($err) { flash('error', $err); redirect($back); }
    if ($mail) ws_owner_mail($id, $mail[0], $mail[1], (string)$w['name']);
    if ($msg) flash('success', $msg);
    if ($go) { $_SESSION['admin_enter'][$id] = time(); $_SESSION['ws'] = $id; user_workspaces(true); redirect(url('dashboard')); }
    redirect($back);
}

$ok = ws_access_where('w');
$conds = ['requests' => "w.approval_status = 'pending_review'", 'active' => $ok, 'idle' => "$ok AND " . po_idle_where(), 'suspended' => "COALESCE(w.approval_status, 'approved') = 'approved' AND NOT ($ok)", 'rejected' => "w.approval_status = 'rejected'", 'all' => '1=1'];
$sel = []; foreach ($conds as $c) $sel[] = "COALESCE(SUM(CASE WHEN $c THEN 1 ELSE 0 END), 0)";
$qc = ''; $qa = []; $qd = vxl_digits($q);
if (preg_match('/^(?:REQ[\s_-]*|#\s*)0*(\d{1,9})$/i', $qd, $m)) { $qc = ' AND w.id = ?'; $qa[] = (int)$m[1]; }
elseif ($q !== '') { // الاسم أو بريد أي عضو أو اسمه أو بيانات الطلب
    $qc = ' AND (' . ar_like('w.name') . ' OR w.request_meta LIKE ? OR w.id = ? OR EXISTS (SELECT 1 FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = w.id AND (u.email LIKE ? OR ' . ar_like('u.name') . ')))';
    $qa = [ar_like_q($q), like_q($q), preg_match('/^0*(\d{1,9})$/', $qd, $m) ? (int)$m[1] : 0, like_q($q), ar_like_q($q)];
}
$st = $pdo->prepare('SELECT ' . implode(', ', $sel) . " FROM workspaces w WHERE COALESCE(w.status, 'active') <> 'deleted'$qc"); $st->execute($qa); $counts = array_combine($tabKeys, array_map('intval', $st->fetch(PDO::FETCH_NUM))); // الأعداد تتبع البحث
if (!isset($_GET['tab']) && $q === '' && !$counts['requests']) $tab = 'active'; // لا طلبات: لا نفتح الصفحة على قائمة فارغة
$where = "COALESCE(w.status,'active') <> 'deleted' AND ({$conds[$tab]})$qc"; $args = $qa;
$st = $pdo->prepare("SELECT COUNT(*) FROM workspaces w WHERE $where"); $st->execute($args); $total = (int)$st->fetchColumn();
[$n, $pages, $off] = pager($total, 25);
$st = $pdo->prepare("SELECT w.*, (SELECT COUNT(*) FROM workspace_users wu WHERE wu.workspace_id = w.id AND wu.status = 'active') members,
    " . po_last_sql() . " last_activity
    FROM workspaces w WHERE $where ORDER BY " . ($tab === 'requests' ? 'w.created_at ASC, w.id ASC' : ($tab === 'idle' ? 'last_activity ASC, w.id' : 'w.name, w.id')) . " LIMIT 25 OFFSET $off");
$st->execute($args); $list = $st->fetchAll();

$decisions = []; $owners = [];
if ($list) {
    $ids = implode(',', array_map('intval', array_column($list, 'id')));
    foreach ($pdo->query("SELECT wu.workspace_id, u.name, u.email FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id IN ($ids) AND wu.role = 'owner' AND wu.status = 'active' ORDER BY u.name")->fetchAll() as $o) $owners[(int)$o['workspace_id']][] = $o;
    foreach ($pdo->query(implode(' UNION ALL ', array_map(function ($w) { return '(SELECT a.*, u.name admin_name FROM ws_approvals a LEFT JOIN users u ON u.id = a.admin_id WHERE a.workspace_id = ' . (int)$w['id'] . ' ORDER BY a.id DESC LIMIT 12)'; }, $list)))->fetchAll() as $x) $decisions[(int)$x['workspace_id']][] = $x;
    foreach ($decisions as &$dl) usort($dl, function ($a, $b) { return (int)$b['id'] - (int)$a['id']; }); unset($dl);
}

render(t('الشركات والطلبات'), 'admin_workspaces', function () use ($list, $owners, $q, $tab, $counts, $decisions, $subLabels, $ver, $total, $n, $pages) {
    $cs = countries(); $hasCap = function_exists('apify_cap') && tnd_apify_on();
    $tabs = ['requests' => t('طلبات جديدة'), 'active' => t('نشطة'), 'idle' => t('بلا نشاط منذ %s يومًا', PO_IDLE_DAYS), 'suspended' => t('متوقفة أو منتهية'), 'rejected' => t('مرفوضة'), 'all' => t('الكل')];
    $acts = ['approve' => t('اعتماد الطلب'), 'reject' => t('رفض'), 'suspend' => t('إيقاف'), 'activate' => t('إعادة تشغيل'), 'billing' => t('تعديل الاشتراك'), 'extend' => t('تمديد الاشتراك'), 'enter' => t('دخول مؤقت للدعم'), 'admin_create' => t('إنشاء من الإدارة'), 'request' => t('طلب إنشاء الشركة'), 'rename' => t('تغيير الاسم'), 'owner' => t('إضافة مالك'), 'delete' => t('حذف'), 'apify_cap' => t('تغيير حد البحث')];
    $states = $subLabels + ['approved' => t('معتمدة'), 'rejected' => t('مرفوضة'), 'pending_review' => t('قيد المراجعة'), 'suspended' => t('موقوفة'), 'deleted' => t('محذوفة'), 'owner' => t('مالك')];
    ?>
    <header class="ui-head"><div><h1><?= e(t('الشركات والطلبات')) ?></h1><p><?= e(t('راجع الطلبات الجديدة وأدر الاشتراكات. كل قرار يُحفظ باسمك، ويصل البريد إلى مالك الشركة عند الاعتماد أو الرفض أو الإيقاف.')) ?></p></div>
      <div><button type="button" class="btn-primary" data-dlg="dw-new"><?= ui_icon('plus', 'w-4 h-4') ?> <?= e(t('شركة جديدة')) ?></button></div></header>
    <nav class="ui-tabs mb-4" aria-label="<?= e(t('حالات الشركات')) ?>">
      <?php foreach ($tabs as $k => $l): ?><a class="<?= $tab === $k ? 'on' : '' ?>" <?= $tab === $k ? 'aria-current="page"' : '' ?> href="<?= e(url('admin_workspaces', array_filter(['tab' => $k, 'q' => $q]))) ?>"><?= e($l) ?> <bdi class="<?= $k === 'requests' && $counts[$k] ? 'badge' : 'text-ink-500' ?>"><?= $counts[$k] ?></bdi></a><?php endforeach; ?>
    </nav>
    <form method="get" class="flex gap-2 mb-4" role="search"><input type="hidden" name="p" value="admin_workspaces"><input type="hidden" name="tab" value="<?= e($q !== '' ? $tab : 'all') ?>">
      <input type="search" name="q" value="<?= e($q) ?>" maxlength="120" class="input !mt-0 flex-1" placeholder="<?= e(t('ابحث باسم الشركة أو بريد أحد أعضائها أو رقم الطلب')) ?>" aria-label="<?= e(t('بحث عن شركة')) ?>"><button class="btn-ghost"><?= e(t('بحث')) ?></button></form>
    <?php if ($q !== ''): ?><p class="text-sm text-ink-500 mb-3" role="status"><?= e(t('عدد النتائج: %s', $total)) ?> · <a class="text-brand-700 underline" href="<?= e(url('admin_workspaces', ['tab' => $tab])) ?>"><?= e(t('مسح البحث')) ?></a></p><?php endif; ?>
    <?php if (!$list) echo '<div class="card">' . ui_empty($q !== '' ? t('لا توجد شركات مطابقة') : ($tab === 'requests' ? t('لا توجد طلبات جديدة') : ($tab === 'idle' ? t('كل الشركات العاملة استخدمها فريقها مؤخرًا') : t('لا توجد شركات هنا'))), $q !== '' ? t('جرّب اسمًا آخر، أو ابحث في تبويب «الكل».') : ($tab === 'requests' ? t('عندما يطلب أحد إنشاء شركة يظهر طلبه هنا لتعتمده أو ترفضه.') : ''), 'building') . '</div>'; ?>
    <div class="space-y-3">
    <?php foreach ($list as $w): $wid = (int)$w['id']; $meta = json_decode((string)($w['request_meta'] ?? ''), true) ?: []; $ap = (string)$w['approval_status']; $susp = ($w['status'] ?? 'active') === 'suspended';
        $gate = ws_access_state($w); $cc = strtoupper((string)($meta['country'] ?? setting('country_' . $wid, '')));
        $d = 'data-v-id="' . $wid . '" data-v-name="' . e($w['name']) . '" data-v-ver="' . $ver($w) . '"'; ?>
      <article class="card p-5" aria-label="<?= e($w['name']) ?>">
        <div class="flex flex-wrap items-start gap-4">
          <span class="w-12 h-12 shrink-0 rounded-2xl bg-brand-50 text-brand-700 text-lg font-bold flex items-center justify-center" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($w['name'], 0, 1))) ?></span>
          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2"><h2 class="font-bold text-ink-900"><?= e($w['name']) ?></h2><bdi class="badge" dir="ltr"><?= e(ws_request_no($w)) ?></bdi>
              <span class="ds-status ds-status--<?= ['pending_review' => 'warn', 'approved' => 'ok'][$ap] ?? 'danger' ?>"><?= e($states[$ap] ?? $ap) ?></span>
              <?php if ($susp): ?><span class="ds-status ds-status--danger"><?= e(t('موقوفة')) ?></span><?php endif; ?>
              <?php if ($ap === 'approved'): ?><span class="ds-status ds-status--<?= $gate['ok'] ? 'ok' : 'warn' ?>"><?= e(t('الاشتراك: %s', !$gate['ok'] && $gate['reason'] === 'expired' ? t('منتهي') : ($subLabels[$w['sub_status']] ?? $w['sub_status']))) ?></span><?php endif; ?>
              <?php if (!empty($w['admin_override'])): ?><span class="badge"><?= e(t('استثناء إداري')) ?></span><?php endif; ?></div>
            <dl class="flex flex-wrap gap-x-4 gap-y-1 mt-2 text-xs text-ink-600">
              <?php $row = function (string $k, string $v, bool $ltr = false) { if ($v !== '') echo '<div><dt class="inline text-ink-500">' . e($k) . ':</dt> <dd class="inline text-ink-800">' . ($ltr ? '<bdi dir="ltr">' . e($v) . '</bdi>' : e($v)) . '</dd></div>'; };
              $row(t('المالك'), implode(is_rtl() ? '، ' : ', ', array_map(function ($o) { return $o['name'] . ' (' . $o['email'] . ')'; }, $owners[$wid] ?? [])) ?: t('بلا مالك'));
              if (is_string($meta['email'] ?? null)) $row(t('بريد الطلب'), $meta['email'], true); if (is_string($meta['contact'] ?? null)) $row(t('للتواصل'), $meta['contact'], true);
              if ($cc && isset($cs[$cc])) $row(t('الدولة'), (string)$cs[$cc][lang() === 'ar' ? 'ar' : 'en']); if (is_string($meta['biz_type'] ?? null)) $row(t('النشاط'), $meta['biz_type']);
              $row(t('الأعضاء'), (string)$w['members']); $row(t('الخطة'), ws_plan_name((string)$w['plan'])); $row(t('ينتهي'), $w['sub_end'] ? adm_day((string)$w['sub_end']) : ''); if ($ap === 'approved') $row(t('الدفع'), !empty($w['payment_verified']) ? t('تم التحقق من الدفع') : t('لم يُؤكَّد بعد'));
              $row(t('أُنشئت'), adm_time((string)$w['created_at'], 'd/m/Y')); $row(t('آخر نشاط للفريق'), adm_time($w['last_activity'])); ?></dl>
            <?php if ($ap === 'rejected' && !empty($w['reject_reason'])): ?><p class="text-xs text-red-700 mt-2"><?= e(t('سبب الرفض:')) ?> <?= e($w['reject_reason']) ?></p><?php endif; ?>
          </div>
        </div>
        <div class="adw-acts flex flex-wrap items-center gap-2 mt-4 pt-4 border-t border-ink-100">
          <?php if ($ap === 'pending_review' || $ap === 'rejected'): ?><button type="button" class="<?= $ap === 'rejected' ? 'btn-ghost' : 'btn-primary' ?> !py-1.5" data-dlg="dw-ok" <?= $d ?>><?= e($ap === 'rejected' ? t('إعادة النظر والاعتماد') : t('اعتماد الطلب')) ?></button><?php endif; ?>
          <?php if ($ap === 'pending_review'): ?><button type="button" class="btn-danger-ghost !py-1.5" data-dlg="dw-no" <?= $d ?>><?= e(t('رفض')) ?></button><?php endif; ?>
          <?php if ($ap === 'approved'): ?>
            <button type="button" class="btn-ghost !py-1.5 text-xs" data-dlg="dw-bill" <?= $d ?> data-v-plan="<?= e($w['plan']) ?>" data-v-sub_status="<?= e($w['sub_status']) ?>" data-v-sub_start="<?= e($w['sub_start']) ?>" data-v-sub_end="<?= e($w['sub_end']) ?>" data-v-payment_verified="<?= (int)!empty($w['payment_verified']) ?>" data-v-admin_override="<?= (int)!empty($w['admin_override']) ?>"><?= e(t('الاشتراك والدفع')) ?></button>
            <button type="button" class="btn-ghost !py-1.5 text-xs" data-dlg="dw-ext" <?= $d ?>><?= e(t('تمديد الاشتراك')) ?></button><?php endif; ?>
          <?php if ($susp): ?><button type="button" class="btn-ghost !py-1.5 text-xs" data-dlg="dw-on" <?= $d ?>><?= e(t('إعادة التشغيل')) ?></button><?php endif; ?>
          <details class="relative ms-auto" data-dropdown><summary class="btn-ghost !py-1.5 text-xs cursor-pointer" aria-label="<?= e(t('إجراءات أخرى لشركة %s', $w['name'])) ?>">⋯</summary><div class="menu end-0 mt-2 !w-64 p-2">
            <?php if ($ap === 'approved'): ?><button type="button" class="menu-item w-full text-start" data-dlg="dw-in" <?= $d ?>><?= e(t('دخول مؤقت للدعم')) ?></button><?php endif; ?>
            <button type="button" class="menu-item w-full text-start" data-dlg="dw-name" <?= $d ?> data-v-new_name="<?= e($w['name']) ?>"><?= e(t('تغيير الاسم')) ?></button>
            <button type="button" class="menu-item w-full text-start" data-dlg="dw-own" <?= $d ?>><?= e(t('إضافة مالك')) ?></button>
            <?php if ($hasCap): ?><button type="button" class="menu-item w-full text-start" data-dlg="dw-cap" <?= $d ?> data-v-cap="<?= apify_cap($wid) ?>" data-v-was="<?= apify_cap($wid) ?>"><?= e(t('حد البحث الشهري')) ?></button><?php endif; ?>
            <a class="menu-item w-full text-start block" href="<?= e(url('admin_activity', ['w' => '#' . $wid])) ?>"><?= e(t('سجل نشاط الشركة')) ?></a>
            <?php if ($ap === 'approved' && !$susp): ?><button type="button" class="menu-item w-full text-start" data-dlg="dw-off" <?= $d ?>><?= e(t('إيقاف الشركة')) ?></button><?php endif; ?>
            <button type="button" class="menu-item w-full text-start text-red-600" data-dlg="dw-del" <?= $d ?>><?= e(t('حذف الشركة')) ?></button></div></details>
        </div>
        <?php if (!empty($decisions[$wid])): ?><details class="mt-3 text-xs"><summary class="cursor-pointer text-ink-600 adm-tap"><?= e(t('سجل القرارات')) ?></summary><ul class="mt-2 space-y-1.5">
          <?php foreach ($decisions[$wid] as $x): $st = function ($s) use ($states) { $s = (string)$s; if (!preg_match('/^([a-z_]+)(?: → (\d{4}-\d\d-\d\d))?( \+ override)?( \+ paid)?$/', $s, $m)) return preg_match('/^\d{4}-\d\d-\d\d$/', $s) ? adm_day($s) : $s;
              return implode(' · ', array_filter([$states[$m[1]] ?? $m[1], !empty($m[2]) ? t('حتى %s', adm_day($m[2])) : '', !empty($m[3]) ? t('استثناء إداري') : '', !empty($m[4]) ? t('تم التحقق من الدفع') : ''])); }; ?>
            <li class="text-ink-700"><b><?= e($acts[$x['action']] ?? $x['action']) ?></b><?php if ((string)$x['old_state'] !== '' || (string)$x['new_state'] !== ''): ?> · <bdi><?= e(implode(is_rtl() ? ' ← ' : ' → ', array_filter([$st($x['old_state']), $st($x['new_state'])], 'strlen'))) ?></bdi><?php endif; ?> · <span class="text-ink-500"><?= e(adm_time((string)$x['created_at'])) ?><?= $x['admin_name'] ? ' · ' . e($x['admin_name']) : '' ?></span><?= (string)$x['reason'] !== '' ? '<div class="text-ink-500 ps-3">' . e(preg_replace('/\+\d+/u', "\u{200E}$0\u{200E}", act_tr('admin.ws_' . $x['action'], (string)$x['reason']))) . '</div>' : '' ?></li><?php endforeach; ?></ul></details><?php endif; ?>
      </article>
    <?php endforeach; ?>
    </div>
    <?= pager_html('admin_workspaces', array_filter(['tab' => $tab, 'q' => $q]), $n, $pages) ?>
    <?php
    $v = '<input type="hidden" name="ver" value="">';
    $in = function (string $id, string $l, string $attr) { return '<label class="block" for="' . $id . '"><span class="label">' . e($l) . '</span><input id="' . $id . '" class="input" ' . $attr . '></label>'; };
    $ta = function (string $id, string $l) { return '<label class="block" for="' . $id . '"><span class="label">' . e($l) . '</span><textarea id="' . $id . '" name="reason" rows="3" maxlength="400" required class="input"></textarea></label>'; };
    $tell = '<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="tell" value="1"> ' . e(t('أرسل بريدًا إلى مالك الشركة بهذا التغيير')) . '</label>';
    $opts = ''; foreach ($subLabels as $k => $l) $opts .= '<option value="' . $k . '">' . e($l) . '</option>';
    $mailA = 'name="owner" type="email" maxlength="190" autocomplete="off" dir="ltr"';
    echo adm_dialog('dw-new', t('شركة جديدة'), 'create', $in('wn-n', t('اسم الشركة'), 'name="name" required maxlength="120"') . $in('wn-o', t('بريد المالك (فارغ = أنت)'), $mailA), t('إنشاء الشركة'), false, t('الشركة التي تنشئها الإدارة تُعتمد مباشرة.'));
    echo adm_dialog('dw-ok', t('اعتماد شركة'), 'approve', $v . $in('wo-n', t('ملاحظة داخلية (اختيارية)'), 'name="note" maxlength="400"'), t('اعتماد الطلب'), false, t('يصل بريد إلى مالك الشركة. الدفع والاشتراك خطوة منفصلة.'));
    echo adm_dialog('dw-no', t('رفض طلب شركة'), 'reject', $v . $ta('wr-r', t('سبب الرفض (يظهر لصاحب الطلب)')), t('رفض الطلب'), true);
    echo adm_dialog('dw-off', t('إيقاف شركة'), 'suspend', $v . $ta('ws-r', t('سبب الإيقاف (يصل إلى المالك)')), t('إيقاف الشركة'), true, t('يتوقف وصول الفريق والمنشورات المجدولة فورًا. البيانات تبقى محفوظة.'));
    echo adm_dialog('dw-on', t('إعادة تشغيل شركة'), 'activate', $v, t('إعادة التشغيل'), false, t('يعود وصول الفريق إن كان الاشتراك ساريًا.'));
    echo adm_dialog('dw-ext', t('تمديد اشتراك'), 'extend', $v . $in('we-d', t('عدد الأيام'), 'name="days" type="number" min="1" max="3650" value="30" required dir="ltr"') . $tell, t('تمديد'), false, t('يبدأ التمديد من تاريخ النهاية الحالي، أو من اليوم إن كان الاشتراك منتهيًا.'));
    echo adm_dialog('dw-in', t('دخول مؤقت إلى'), 'enter', $in('wi-r', t('سبب الدخول'), 'name="reason" required maxlength="200"'), t('دخول'), false, t('ينتهي الدخول بعد ساعتين، ويرى مالك الشركة وقته واسمك وسببه في صفحة الفريق.'));
    echo adm_dialog('dw-name', t('تغيير اسم'), 'rename', $v . $in('wm-n', t('الاسم الجديد'), 'name="new_name" required maxlength="120"'), t('حفظ'));
    echo adm_dialog('dw-own', t('إضافة مالك إلى'), 'owner', $v . $in('wo-e', t('بريد المالك الجديد'), $mailA . ' required'), t('إضافة المالك'), false, t('للمالك كل الصلاحيات على الشركة. يبقى المالكون الحاليون كما هم.'));
    if ($hasCap) echo adm_dialog('dw-cap', t('حد البحث الشهري لشركة'), 'apify_cap', $v . '<input type="hidden" name="was" value="">' . $in('wc-c', t('أقصى عدد عمليات في الشهر'), 'name="cap" type="number" min="0" max="1000000" required dir="ltr"'), t('حفظ'));
    echo adm_dialog('dw-bill', t('اشتراك شركة'), 'billing', $v . $in('wb-p', t('الخطة'), 'name="plan" maxlength="40"') . '<label class="block" for="wb-s"><span class="label">' . e(t('حالة الاشتراك')) . '</span><select id="wb-s" name="sub_status" class="input">' . $opts . '</select></label>'
        . '<div class="grid grid-cols-2 gap-3">' . $in('wb-a', t('البداية'), 'type="date" name="sub_start" dir="ltr"') . $in('wb-z', t('النهاية (فارغة = بلا نهاية)'), 'type="date" name="sub_end" dir="ltr"') . '</div>'
        . '<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="payment_verified" value="1"> ' . e(t('تم التحقق من الدفع')) . '</label><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="admin_override" value="1"> ' . e(t('استثناء إداري: السماح بالدخول مهما كانت حالة الاشتراك')) . '</label>' . $tell, t('حفظ الاشتراك'));
    echo adm_dialog('dw-del', t('حذف شركة'), 'delete', $v . '<p class="text-sm">' . e(t('اكتب هذا الاسم للتأكيد:')) . ' <b data-t="name"></b></p>' . $in('wd-c', t('اسم الشركة'), 'name="confirm" required autocomplete="off"') . admin_password_field('wd-a'), t('حذف الشركة'), true, t('يفقد كل الأعضاء وصولهم، وتتوقف التكاملات والروابط العامة، ولا يمكن إعادتها من هنا.'));
    echo adm_js();
}, ['hideTitle' => true]);
