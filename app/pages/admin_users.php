<?php
/** إدارة المنصة: كل المستخدمين (لمدير النظام) */
admin_only();
$pdo = db();
$me = current_user();
$filterKeys = ['', 'admin', 'suspended', 'inactive'];
$q = in_str($_GET, 'q', 120);
$f = in_str($_GET, 'f', 20); if (!in_array($f, $filterKeys, true)) $f = '';

if (isset($_GET['ws_find'])) { // شركات نافذة «مستخدم جديد» عند الكتابة، بدل تحميلها كلها مع الصفحة
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); session_write_close();
    $k = in_str($_GET, 'ws_find', 120); $id = preg_match('/^(?:REQ[\s_-]*|#)?0*(\d{1,9})$/i', vxl_digits($k), $m) ? (int)$m[1] : 0;
    $st = $pdo->prepare("SELECT w.* FROM workspaces w WHERE COALESCE(w.status, 'active') <> 'deleted' AND (w.id = ? OR " . ar_like('w.name') . ') ORDER BY w.id = ? DESC, w.name, w.id LIMIT 21'); $st->execute([$id, ar_like_q($k), $id]); $l = $st->fetchAll();
    exit(json_encode(['more' => count($l) > 20, 'l' => array_map(function ($w) { $s = ws_access_state($w); return ['id' => (int)$w['id'], 'n' => (string)$w['name'], 'no' => ws_request_no($w), 'r' => array_map(function ($k, $n) { return [(string)$k, $n]; }, array_keys($ro = role_options((int)$w['id'])), $ro), 'w' => $s['ok'] ? '' : $s['label']]; }, array_slice($l, 0, 20))], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)in_str($_POST, 'id', 12);
    $action = in_str($_POST, 'action', 20);
    $back = url('admin_users', array_filter(['q' => $q, 'f' => $f, 'n' => (int)in_str($_GET, 'n', 9) ?: null]));

    if ($action === 'create') {
        $name = in_str($_POST, 'name', 120);
        $email = strtolower(in_str($_POST, 'email', 200));
        $pass = in_pass('password');
        $wsId = (int)in_str($_POST, 'workspace', 12);
        $role = in_str($_POST, 'ws_role', 20);
        $mkAdmin = !empty($_POST['admin']);
        $wsRow = null;
        if ($wsId) { $st = $pdo->prepare("SELECT * FROM workspaces WHERE id = ? AND COALESCE(status, 'active') <> 'deleted'"); $st->execute([$wsId]); $wsRow = $st->fetch() ?: null; }
        if ($ne = name_error('name', 120, t('اكتب الاسم وبريدًا إلكترونيًا صحيحًا.'))) {
            flash('error', $ne);
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            flash('error', t('اكتب الاسم وبريدًا إلكترونيًا صحيحًا.'));
        } elseif (!$wsId && in_str($_POST, 'workspace_q', 120) !== '') {
            flash('error', t('اختر الشركة من القائمة، أو امسح ما كتبته.'));
        } elseif ($wsId && !$wsRow) {
            flash('error', t('الشركة المختارة لم تعد موجودة.'));
        } elseif ($wsRow && !valid_role($role, $wsId)) {
            flash('error', t('اختر دور المستخدم في الشركة.'));
        } elseif ($pwe = password_rule_error($pass)) {
            flash('error', $pwe);
        } elseif ($mkAdmin && ($ae = admin_password_error())) {
            flash('error', $ae);
        } else {
            $pdo->beginTransaction(); // الحساب وعضويته معًا
            try {
                $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)")
                    ->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT), $mkAdmin ? 'admin' : 'user']);
                $uid = (int)$pdo->lastInsertId();
                // الدعوات المرسلة إلى هذا البريد لا تُسلَّم هنا: البريد لم يُثبت، ورابط الدعوة المرسل إليه هو الإثبات (كما في التسجيل)
                if ($wsRow) $pdo->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, ?, 'active')")->execute([$wsId, $uid, $role]);
                $pdo->commit();
                log_activity('admin.user_create', $mkAdmin ? note_list([$email, ' · ', note('مدير منصة'), $wsRow ? ' · ' . $wsRow['name'] : ''], '') : $email . ($wsRow ? ' · ' . $wsRow['name'] : ''));
                flash('success', t('أُنشئ حساب %s.', $email));
                if ($wsRow && !($wa = ws_access_state($wsRow))['ok']) flash('info', t('لن يتمكن هذا الحساب من استخدام شركة «%s» الآن. حالتها: %s', $wsRow['name'], $wa['label']));
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $dup = $ex instanceof PDOException && (string)$ex->getCode() === '23000';
                if (!$dup) error_log('admin user_create: ' . $ex->getMessage());
                flash('error', $dup ? t('هذا البريد مسجّل من قبل.') : t('تعذّر إنشاء الحساب، ولم يتغير شيء. حاول مرة أخرى.'));
            }
        }
        redirect($back);
    }

    $st = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $st->execute([$id]);
    $u = $st->fetch();
    if (!$u) { flash('error', t('هذا الحساب لم يعد موجودًا.')); redirect($back); }
    $self = (int)$u['id'] === (int)$me['id']; $isAdm = $u['role'] === 'admin'; $label = $u['name'] . ' (' . $u['email'] . ')';

    switch ($action) {
        case 'admin':
        case 'unadmin':
            if ($self) { flash('error', t('لا يمكنك تغيير صلاحيتك بنفسك.')); break; }
            if ($action === 'admin' && ($u['status'] ?? 'active') !== 'active') { flash('error', t('شغّل الحساب قبل منحه صلاحية الإدارة.')); break; }
            if ($ae = admin_password_error()) { flash('error', $ae); break; }
            $pdo->beginTransaction();
            if ($action === 'unadmin' && admins_lock_count() < 2) { $pdo->rollBack(); flash('error', t('يجب أن يبقى مدير واحد على الأقل للمنصة.')); break; }
            $up = $pdo->prepare("UPDATE users SET role = ? WHERE id = ? AND role = ?"); $up->execute([$action === 'admin' ? 'admin' : 'user', $id, $u['role']]);
            $pdo->commit();
            if ($up->rowCount()) log_activity('admin.user_' . $action, $u['email']);
            flash('success', $action === 'admin' ? t('أصبح %s مدير منصة.', $u['name']) : t('لم يعد %s مدير منصة.', $u['name']));
            break;
        case 'suspend':
        case 'activate':
            if ($self) { flash('error', t('لا يمكنك إيقاف حسابك بنفسك.')); break; }
            if ($action === 'suspend' && $isAdm) { flash('error', t('أزل صلاحية مدير المنصة من هذا الحساب قبل إيقافه.')); break; }
            $up = $pdo->prepare($action === 'suspend' ? "UPDATE users SET status = 'suspended' WHERE id = ? AND role <> 'admin' AND COALESCE(status, 'active') <> 'suspended'" : "UPDATE users SET status = 'active' WHERE id = ? AND COALESCE(status, 'active') <> 'active'"); $up->execute([$id]);
            if (!$up->rowCount()) { flash('info', t('لم يتغير شيء: تغيّرت حالة هذا الحساب من قبل.')); break; }
            log_activity('admin.user_' . $action, $u['email']);
            $sole = $action === 'suspend' ? array_column(array_filter(user_sole_owner_of($id)), 'name') : [];
            flash('success', $action === 'suspend' ? t('أُوقف الحساب، وسيخرج من المنصة فورًا.') : t('عاد الحساب إلى العمل.'));
            if ($sole) flash('info', t('هذا الحساب هو المالك الوحيد في: %s. عيّن مالكًا آخر حتى لا تبقى بلا مسؤول.', implode('، ', $sole)));
            break;
        case 'pass_link': // رابط لمرة واحدة يختار به صاحب الحساب كلمة مروره بنفسه. قوته قوة تغيير كلمة المرور، فيطلب التأكيد نفسه
            $J = function (array $o) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); exit(json_encode($o, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); };
            if ($self) $J(['error' => t('غيّر كلمة مرورك من صفحة حسابك.')]);
            if ($isAdm) $J(['error' => t('هذا حساب مدير منصة آخر. أزل صلاحية الإدارة منه أولًا.')]);
            if (($u['status'] ?? 'active') === 'suspended') $J(['error' => t('الحساب موقوف، فلن يعمل الرابط. شغّل الحساب أولًا.')]);
            if ($ae = admin_password_error()) $J(['error' => $ae, 'field' => 'admin_password']);
            $tok = bin2hex(random_bytes(32));
            $pdo->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$id]); // رابط واحد صالح في كل وقت
            $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR))')->execute([$id, hash('sha256', $tok)]);
            log_activity('admin.user_pass_link', $u['email']);
            sec_mail($u, t('أُنشئ رابط لتغيير كلمة مرور حسابك'), t('أنشأ مدير المنصة رابطًا لتغيير كلمة مرور حسابك، وسيرسله إليك بنفسه. إن لم تطلب ذلك فتواصل مع إدارة المنصة.'));
            $J(['ok' => true, 'link' => clean_url((site_base() ?: base_url()) . '/index.php?p=reset&t=' . $tok)]);
        case 'password':
            if ($self) { flash('error', t('غيّر كلمة مرورك من صفحة حسابك.')); break; }
            if ($isAdm) { flash('error', t('هذا حساب مدير منصة آخر. أزل صلاحية الإدارة منه أولًا.')); break; }
            if ($ae = admin_password_error()) { flash('error', $ae); break; }
            if ($pwe = password_rule_error(in_pass('password'))) { flash('error', $pwe); break; }
            $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ? AND role <> 'admin'")->execute([password_hash(in_pass('password'), PASSWORD_DEFAULT), $id]);
            $pdo->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$id]); sess_end($id);
            throttle_clear('acc', strtolower((string)$u['email']));
            log_activity('admin.user_password', $u['email']);
            mail_after_response([(string)$u['email']], t('تم تغيير كلمة مرور حسابك'), '<p dir="auto">' . e(t('غيّر مدير المنصة كلمة مرور حسابك، وخرج حسابك من كل الأجهزة. إن لم تطلب ذلك فاطلب رابط استعادة من صفحة الدخول.')) . '</p>');
            flash('success', t('تغيّرت كلمة مرور %s، وخرج حسابه من كل الأجهزة.', $u['name']));
            break;
        case 'tfa_off':
            if ($self) { flash('error', t('أوقف التحقق بخطوتين من صفحة حسابك.')); break; }
            if ($isAdm) { flash('error', t('هذا حساب مدير منصة آخر. أزل صلاحية الإدارة منه أولًا.')); break; }
            if ($ae = admin_password_error()) { flash('error', $ae); break; }
            if (!tfa_disable($id)) { flash('info', t('التحقق بخطوتين غير مفعّل على هذا الحساب.')); break; }
            log_activity('admin.user_tfa_off', $u['email']);
            sec_mail($u, t('أُوقف التحقق بخطوتين في حسابك'), t('أوقف مدير المنصة التحقق بخطوتين في حسابك. إن لم تطلب ذلك فغيّر كلمة مرورك وتواصل مع إدارة المنصة.'));
            flash('success', t('أُوقف التحقق بخطوتين لحساب %s. يدخل الآن بكلمة المرور وحدها.', $u['name']));
            break;
        case 'impersonate':
            if ($self) { flash('error', t('هذا حسابك أنت.')); break; }
            if (($u['status'] ?? 'active') !== 'active') { flash('error', t('الحساب موقوف. شغّله أولًا.')); break; }
            if ($isAdm && !is_platform_owner((int)$me['id'])) { flash('error', t('لا يمكن الدخول بحساب مدير منصة آخر.')); break; }
            $why = in_str($_POST, 'reason', 200);
            if ($why === '') { flash('error', t('اكتب سبب الدخول. يُحفظ في سجل النشاط.')); break; }
            log_activity('admin.impersonate', $u['email'] . ' - ' . $why);
            $ifp = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?'); $ifp->execute([(int)$me['id']]); $fp = substr(hash('sha256', (string)$ifp->fetchColumn()), 0, 16);
            $isk = (string)($_SESSION['sk'] ?? ''); session_regenerate_id(true);
            // جلسة جديدة تمامًا: لا وصول دعم ولا بصمة كلمة مرور من جلسة المدير
            $_SESSION = ['uid' => (int)$u['id'], 'impersonator' => (int)$me['id'], 'imp_pwfp' => $fp, 'imp_sk' => $isk, 'imp_at' => time()]; // تغيّر كلمة مرور المدير يُغلق الجلسة
            redirect(url('dashboard'));
            break;
        case 'delete':
            if ($self) { flash('error', t('لا يمكنك حذف حسابك بنفسك من هنا.')); break; }
            if (strcasecmp(in_str($_POST, 'confirm', 200), (string)$u['email']) !== 0) { flash('error', t('اكتب البريد الإلكتروني للحساب كما هو لتأكيد الحذف.')); break; }
            if ($ae = admin_password_error()) { flash('error', $ae); break; }
            if ($de = user_delete($id)) { flash('error', $de); break; }
            sec_forget($id);
            log_activity('admin.user_delete', $label);
            flash('success', t('حُذف حساب %s.', $u['email']));
            break;
        default:
            flash('error', t('إجراء غير معروف.'));
    }
    redirect($back);
}

$conds = ['' => '1=1', 'admin' => "u.role = 'admin'", 'suspended' => "COALESCE(u.status, 'active') <> 'active'", 'inactive' => '(u.last_login_at IS NULL OR u.last_login_at < NOW() - INTERVAL 30 DAY)'];
$qc = $q !== '' ? ' AND (' . ar_like('u.name') . ' OR u.email LIKE ?)' : ''; $args = $q !== '' ? [ar_like_q($q), like_q($q)] : []; // الأعداد تتبع البحث
$st = $pdo->prepare('SELECT COUNT(*) c0, COALESCE(SUM(' . $conds['admin'] . '),0) c1, COALESCE(SUM(' . $conds['suspended'] . '),0) c2, COALESCE(SUM(' . $conds['inactive'] . '),0) c3 FROM users u WHERE 1=1' . $qc); $st->execute($args); $counts = $st->fetch(PDO::FETCH_NUM);
$counts = array_combine($filterKeys, array_map('intval', $counts));
$where = $conds[$f] . $qc;
$st = $pdo->prepare("SELECT COUNT(*) FROM users u WHERE $where"); $st->execute($args); $total = (int)$st->fetchColumn();
[$n, $pages, $off] = pager($total, 50);
$st = $pdo->prepare("SELECT u.id, u.name, u.email, u.role, u.status, u.last_login_at, u.created_at FROM users u WHERE $where ORDER BY u.created_at DESC, u.id DESC LIMIT 50 OFFSET $off");
$st->execute($args); $list = $st->fetchAll();
$wsOf = []; $tfaIds = array_flip((array)sec_try(function () { return db()->query('SELECT user_id FROM user_2fa')->fetchAll(PDO::FETCH_COLUMN); }, []));
if ($list) foreach ($pdo->query("SELECT wu.user_id, wu.role, w.id, w.name FROM workspace_users wu JOIN workspaces w ON w.id = wu.workspace_id AND COALESCE(w.status, 'active') <> 'deleted' WHERE wu.status = 'active' AND wu.user_id IN (" . implode(',', array_map('intval', array_column($list, 'id'))) . ') ORDER BY w.name')->fetchAll() as $r) $wsOf[(int)$r['user_id']][] = $r;

render(t('المستخدمين'), 'admin_users', function () use ($list, $q, $f, $me, $counts, $wsOf, $total, $n, $pages, $tfaIds) {
    $filters = ['' => t('الكل'), 'admin' => t('مديرو المنصة'), 'suspended' => t('الموقوفون'), 'inactive' => t('لم يدخلوا منذ 30 يومًا')];
    ?>
    <header class="ui-head"><div><h1><?= e(t('المستخدمين')) ?></h1><p><?= e(t('حسابات المنصة وصلاحياتها. كل إجراء هنا يُحفظ في سجل النشاط.')) ?></p></div>
      <div><button type="button" class="btn-primary" data-dlg="du-new"><?= ui_icon('plus', 'w-4 h-4') ?> <?= e(t('مستخدم جديد')) ?></button></div></header>
    <nav class="ui-tabs mb-4" aria-label="<?= e(t('تصفية المستخدمين')) ?>">
      <?php foreach ($filters as $k => $l): ?><a class="<?= $f === $k ? 'on' : '' ?>" <?= $f === $k ? 'aria-current="page"' : '' ?> href="<?= e(url('admin_users', array_filter(['f' => $k, 'q' => $q]))) ?>"><?= e($l) ?> <bdi class="text-ink-500"><?= $counts[$k] ?></bdi></a><?php endforeach; ?>
    </nav>
    <form method="get" class="flex gap-2 mb-4" role="search">
      <input type="hidden" name="p" value="admin_users"><?php if ($f): ?><input type="hidden" name="f" value="<?= e($f) ?>"><?php endif; ?>
      <input type="search" name="q" value="<?= e($q) ?>" maxlength="120" class="input !mt-0 flex-1" placeholder="<?= e(t('ابحث بالاسم أو البريد الإلكتروني')) ?>" aria-label="<?= e(t('بحث عن مستخدم')) ?>">
      <button class="btn-ghost"><?= e(t('بحث')) ?></button>
    </form>
    <?php if ($q !== ''): ?><p class="text-sm text-ink-500 mb-3" role="status"><?= e(t('عدد النتائج: %s', $total)) ?> · <a class="text-brand-700 underline" href="<?= e(url('admin_users', array_filter(['f' => $f]))) ?>"><?= e(t('مسح البحث')) ?></a></p><?php endif; ?>
    <?php if (!$list): echo '<div class="card">' . ui_empty(t('لا توجد حسابات مطابقة'), $q !== '' ? t('جرّب اسمًا آخر أو امسح البحث.') : '', 'users') . '</div>'; else: ?>
    <div class="card">
      <table class="w-full text-sm adm-tbl" data-no-search>
        <caption class="sr-only"><?= e(t('المستخدمين')) ?></caption>
        <thead class="text-ink-500 text-xs border-b border-ink-200"><tr>
          <?php foreach ([t('المستخدم'), t('الشركات'), t('آخر دخول'), t('الحالة')] as $h): ?><th scope="col" class="text-start font-medium px-4 py-3"><?= e($h) ?></th><?php endforeach; ?>
          <th scope="col" class="px-4 py-3"><span class="sr-only"><?= e(t('إجراءات')) ?></span></th></tr></thead>
        <tbody>
        <?php foreach ($list as $u): $self = (int)$u['id'] === (int)$me['id']; $susp = ($u['status'] ?? 'active') !== 'active'; $adm = $u['role'] === 'admin';
          $d = 'data-v-id="' . (int)$u['id'] . '" data-v-name="' . e($u['name']) . '" data-v-email="' . e($u['email']) . '"'; ?>
          <tr class="border-b border-ink-100 last:border-0 align-top">
            <td class="px-4 py-3"><div class="flex items-center gap-3"><?= avatar(null, $u['name'], 'w-9 h-9') ?><div class="min-w-0">
              <div class="font-medium text-ink-900 adm-any"><?= e($u['name']) ?><?= $self ? ' <span class="text-xs text-ink-500">' . e(t('(أنت)')) . '</span>' : '' ?><?php if ($adm): ?> <span class="badge"><?= e(t('مدير منصة')) ?></span><?php endif; ?></div>
              <div class="text-xs text-ink-500 " style="overflow-wrap:anywhere"><bdi dir="ltr"><?= str_replace('@', '<wbr>@', e($u['email'])) ?></bdi></div></div></div></td>
            <td class="px-4 py-3 text-ink-700 text-xs adm-any" data-l="<?= e(t('الشركات')) ?>"><?php $wl = $wsOf[(int)$u['id']] ?? []; echo $wl ? implode(is_rtl() ? '، ' : ', ', array_map(function ($w) { return '<a class="hover:underline adm-tap" href="' . e(url('admin_workspaces', ['tab' => 'all', 'q' => ws_request_no($w)])) . '">' . e($w['name']) . '</a>' . ($w['role'] === 'owner' ? ' <span class="text-ink-500">(' . e(t('مالك')) . ')</span>' : ''); }, array_slice($wl, 0, 5))) . (count($wl) > 5 ? ' +' . (count($wl) - 5) : '') : e(t('بلا شركة')); ?></td>
            <td class="px-4 py-3 text-ink-500 text-xs" data-l="<?= e(t('آخر دخول')) ?>"><?= e($u['last_login_at'] ? adm_time((string)$u['last_login_at']) : t('لم يدخل بعد')) ?></td>
            <td class="px-4 py-3" data-l="<?= e(t('الحالة')) ?>"><span class="ds-status <?= $susp ? 'ds-status--danger' : 'ds-status--ok' ?>"><?= e($susp ? t('موقوف') : t('نشط')) ?></span></td>
            <td class="px-4 py-3"><?php if (!$self): ?><div class="flex items-center justify-end gap-2">
              <details class="relative" data-dropdown><summary class="btn-ghost !py-1 text-xs cursor-pointer" aria-label="<?= e(t('إجراءات %s', $u['name'])) ?>">⋯</summary>
                <div class="menu end-0 mt-2 !w-64 p-2">
                  <?php if (!$susp && (!$adm || is_platform_owner((int)$me['id']))): ?><button type="button" class="menu-item w-full text-start" data-dlg="du-imp" <?= $d ?>><?= e(t('الدخول بحسابه')) ?></button><?php endif; ?>
                  <?php if (!$susp && !$adm): ?><button type="button" class="menu-item w-full text-start" data-dlg="du-link" <?= $d ?>><?= e(t('رابط لتغيير كلمة المرور بنفسه')) ?></button><?php endif; ?>
                  <?php if (!$adm): ?><button type="button" class="menu-item w-full text-start" data-dlg="du-pass" <?= $d ?>><?= e(t('تعيين كلمة مرور جديدة')) ?></button><?php endif; ?>
                  <?php if (!$adm && isset($tfaIds[(int)$u['id']])): ?><button type="button" class="menu-item w-full text-start" data-dlg="du-tfa" <?= $d ?>><?= e(t('إيقاف التحقق بخطوتين')) ?></button><?php endif; ?>
                  <button type="button" class="menu-item w-full text-start" data-dlg="<?= $adm ? 'du-unadm' : 'du-adm' ?>" <?= $d ?>><?= e($adm ? t('إزالة صلاحية مدير المنصة') : t('منح صلاحية مدير المنصة')) ?></button>
                  <?php if (!$adm): ?>
                  <form method="post" data-confirm="<?= e($susp ? t('إعادة تشغيل حساب %s؟', $u['name']) : t('إيقاف حساب %s؟ سيخرج من المنصة فورًا، وتتوقف رموز المساعد الخارجي الخاصة به.', $u['name'])) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="<?= $susp ? 'activate' : 'suspend' ?>"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                    <button class="menu-item w-full text-start"><?= e($susp ? t('تشغيل الحساب') : t('إيقاف الحساب')) ?></button></form>
                  <button type="button" class="menu-item w-full text-start text-red-600" data-dlg="du-del" <?= $d ?>><?= e(t('حذف الحساب')) ?></button><?php endif; ?>
                </div></details></div><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?= pager_html('admin_users', array_filter(['f' => $f, 'q' => $q]), $n, $pages) ?>
    <?php endif;
    $in = function (string $id, string $l, string $attr) { return '<label class="block" for="' . $id . '"><span class="label">' . e($l) . '</span><input id="' . $id . '" class="input" ' . $attr . '></label>'; };
    $np = 'name="password" type="password" minlength="8" maxlength="72" required autocomplete="new-password" dir="ltr"';
    echo adm_dialog('du-new', t('مستخدم جديد'), 'create', $in('un-n', t('الاسم'), 'name="name" required maxlength="120" autocomplete="off"') . $in('un-e', t('البريد الإلكتروني'), 'name="email" type="email" required maxlength="190" autocomplete="off" dir="ltr"') . $in('un-p', t('كلمة المرور (8 أحرف على الأقل)'), $np)
        . '<div data-wsfind="' . e(url('admin_users')) . '" data-none="' . e(t('لا توجد شركات مطابقة')) . '" data-more="' . e(t('النتائج كثيرة. اكتب جزءًا أطول من الاسم.')) . '" data-fail="' . e(t('تعذّر البحث. حاول مرة أخرى.')) . '" data-pick="' . e(t('اختر الشركة من القائمة، أو امسح ما كتبته.')) . '"><label class="block" for="un-w"><span class="label">' . e(t('إضافته إلى شركة (اختياري)')) . '</span><input id="un-w" name="workspace_q" class="input" maxlength="120" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="un-l" aria-autocomplete="list" placeholder="' . e(t('اكتب اسم الشركة أو رقمها')) . '"></label><input type="hidden" name="workspace" value="0"><ul id="un-l" class="adm-wsl" role="listbox" aria-label="' . e(t('الشركات')) . '" hidden></ul><p class="text-xs text-ink-600 mt-1" role="status" data-m></p></div>'
        . '<label class="block" for="un-r"><span class="label">' . e(t('دوره في الشركة')) . '</span><select id="un-r" name="ws_role" class="input" disabled title="' . e(t('اختر الشركة أولًا')) . '" required><option value="">' . e(t('اختر الدور')) . '</option></select></label>'
        . '<details><summary class="text-sm cursor-pointer text-ink-700">' . e(t('منحه صلاحية إدارة المنصة كلها')) . '</summary><div class="space-y-3 pt-3"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="admin" value="1"> ' . e(t('مدير منصة')) . '</label>' . str_replace(' required', '', admin_password_field('un-a')) . '</div></details>', t('إنشاء الحساب'));
    echo adm_dialog('du-imp', t('الدخول بحساب'), 'impersonate', $in('ui-r', t('سبب الدخول'), 'name="reason" required maxlength="200"'), t('دخول'), false, is_platform_owner((int)(current_user()['id'] ?? 0)) ? t('ستدخل بحساب هذا المستخدم بكل الصلاحيات، ومنها بريده ومحادثاته. يُحفظ دخولك وسببه في سجل النشاط.') : t('سترى المنصة كما يراها هذا المستخدم. يُحفظ دخولك وسببه في سجل النشاط.'));
    echo str_replace('<form method="post"', '<form method="post" data-no-ajax data-plink data-fail="' . e(t('تعذّر إنشاء الرابط. حاول مرة أخرى.')) . '"', adm_dialog('du-link', t('رابط تغيير كلمة المرور لحساب'), 'pass_link', admin_password_field('ul-a')
        . '<p class="text-sm text-red-600" role="alert" data-err hidden></p><div data-out hidden class="space-y-2"><label class="block" for="ul-l"><span class="label">' . e(t('الرابط جاهز. أرسله إلى صاحب الحساب وحده')) . '</span><input id="ul-l" class="input" dir="ltr" readonly></label>'
        . '<div class="flex flex-wrap gap-2"><button type="button" class="btn-primary" data-pcopy data-done="' . e(t('نُسخ')) . '">' . e(t('نسخ الرابط')) . '</button><a class="btn-ghost" data-pwa target="_blank" rel="noopener noreferrer" data-msg="' . e(t('اختر كلمة مرور جديدة لحسابك من هذا الرابط. يعمل مرة واحدة خلال 24 ساعة:')) . '">' . e(t('إرسال عبر واتساب')) . '</a></div><p class="text-xs text-ink-500">' . e(t('لن يظهر الرابط مرة أخرى بعد إغلاق النافذة.')) . '</p></div>',
        t('إنشاء الرابط'), false, t('يفتح صاحب الحساب الرابط ويختار كلمة مروره بنفسه. يعمل مرة واحدة خلال 24 ساعة، ويلغي أي رابط سابق. لا تتغير كلمة المرور الحالية حتى يستخدمه.')));
    echo adm_dialog('du-pass', t('كلمة مرور جديدة لحساب'), 'password', $in('up-p', t('كلمة المرور الجديدة'), $np) . admin_password_field('up-a'), t('حفظ كلمة المرور'), false, t('سيخرج الحساب من كل الأجهزة، ويصل إلى صاحبه بريد يخبره بالتغيير.'));
    echo adm_dialog('du-tfa', t('إيقاف التحقق بخطوتين لحساب'), 'tfa_off', admin_password_field('ut-a'), t('إيقاف التحقق بخطوتين'), true, t('استخدمه فقط إذا فقد صاحب الحساب هاتفه ورموزه الاحتياطية، وبعد أن تتأكد من هويته. يصله بريد بذلك.'));
    echo adm_dialog('du-adm', t('منح صلاحية الإدارة إلى'), 'admin', admin_password_field('ua-a'), t('منح الصلاحية'), false, t('سيتمكن من رؤية كل الشركات والمستخدمين وتغيير إعدادات المنصة كلها.'));
    echo adm_dialog('du-unadm', t('إزالة صلاحية الإدارة من'), 'unadmin', admin_password_field('ux-a'), t('إزالة الصلاحية'), true);
    echo adm_dialog('du-del', t('حذف حساب'), 'delete', '<p class="text-sm">' . e(t('اكتب هذا البريد للتأكيد:')) . ' <bdi dir="ltr" class="font-semibold" data-t="email"></bdi></p>' . $in('ud-c', t('البريد الإلكتروني للحساب'), 'name="confirm" required autocomplete="off" dir="ltr"') . admin_password_field('ud-a'), t('حذف الحساب نهائيًا'), true, t('لا يمكن التراجع. يخرج من كل الشركات، وتبقى المنشورات والبيانات التي أضافها في شركاتها.'));
    echo adm_js();
}, ['hideTitle' => true]);
