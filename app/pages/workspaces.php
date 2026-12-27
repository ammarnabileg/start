<?php
/** شركاتي: إنشاء شركة، والرد على الدعوات */
$pdo = db();
$me = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'add') {
        $name = trim((string)($_POST['name'] ?? ''));
        if ($name === '') {
            flash('error', t('اكتب اسم الشركة.'));
            redirect(url('workspaces'));
        }
        // التوقيت من متصفح المستخدم (شركة في الرياض تاخد توقيت الرياض، مش القاهرة الافتراضي) - المنشورات المجدولة بتعتمد عليه
        $tz = (string)($_POST['tz'] ?? ''); if (!in_array($tz, timezone_identifiers_list(), true)) $tz = 'Africa/Cairo';
        $cc = strtoupper(preg_replace('/[^A-Za-z]/', '', (string)($_POST['country'] ?? '')));
        $meta = [
            'admin_name' => mb_substr(trim((string)($_POST['admin_name'] ?? $me['name'])), 0, 120),
            'email' => mb_substr(trim((string)($_POST['email'] ?? $me['email'])), 0, 160),
            'contact' => mb_substr(trim((string)($_POST['contact'] ?? '')), 0, 120),
            'country' => $cc,
            'timezone' => $tz,
            'biz_type' => mb_substr(trim((string)($_POST['biz_type'] ?? '')), 0, 120),
            'plan' => mb_substr(trim((string)($_POST['plan'] ?? '')), 0, 40),
            'submitted_at' => gmdate('Y-m-d H:i:s'),
        ];
        // مدير المنصة لو أنشأ شركة بنفسه: تتعتمد ضمن إجراء إداري صريح ومسجّل (مش قيد المراجعة)
        $adminCreate = is_admin();
        // الإنشاء كله في معاملة واحدة عشان ميحصلش صف شركة بدون مالك عند أي خطأ
        $pdo->beginTransaction();
        try {
            $pdo->prepare("INSERT INTO workspaces (name, created_by, timezone, approval_status, sub_status, plan, legacy, reviewed_by, reviewed_at, request_meta)
                VALUES (?, ?, ?, ?, ?, ?, 0, ?, " . ($adminCreate ? 'NOW()' : 'NULL') . ", ?)")
                ->execute([mb_substr($name, 0, 120), $me['id'], $tz,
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
            flash('error', t('حصلت مشكلة أثناء إنشاء الطلب. حاول تاني.'));
            redirect(url('workspaces'));
        }
        user_workspaces(true);
        log_activity('workspace.add', $name);
        if ($adminCreate) {
            $_SESSION['ws'] = $wid;
            flash('success', t('اتعملت شركة "%s" ومعتمدة (إجراء إداري). اربطها من صفحة التكاملات عشان تبدأ.', $name));
            redirect(url('connectors'));
        }
        $_SESSION['ws'] = $wid; // عشان صفحة الحالة تفتح على الطلب الجديد
        flash('success', t('تم استلام طلب شركة "%s" وهو قيد المراجعة.', $name));
        redirect(url('ws_status', ['id' => $wid]));
    }

    if ($action === 'cancel_request') {
        // المستخدم يقدر يلغي طلبه طول ما هو قيد المراجعة (بيحذف الشركة والعضوية نهائيًا)
        $st = $pdo->prepare("SELECT w.name, w.approval_status FROM workspaces w
            JOIN workspace_users wu ON wu.workspace_id = w.id
            WHERE w.id = ? AND wu.user_id = ? AND wu.role = 'owner' AND wu.status = 'active'");
        $st->execute([$id, $me['id']]);
        $row = $st->fetch();
        if (!$row) { flash('error', t('الطلب ده مش موجود.')); redirect(url('workspaces')); }
        if (($row['approval_status'] ?? '') !== 'pending_review') { flash('error', t('مينفعش تلغي الطلب في حالته الحالية.')); redirect(url('ws_status', ['id' => $id])); }
        require_once ROOT_DIR . '/app/ws_purge.php'; ws_purge((int)$id);
        log_activity('workspace.cancel_request', (string)$row['name']);
        user_workspaces(true);
        flash('success', t('تم إلغاء الطلب.'));
        redirect(url('workspaces'));
    }

    if ($action === 'accept' || $action === 'decline') {
        $st = $pdo->prepare("SELECT 1 FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'pending' AND (created_at > NOW() - INTERVAL 30 DAY OR ? = 'decline')"); // المنتهية تُرفض ولا تُقبل
        $st->execute([$id, $me['id'], $action]);
        $wlog = function (string $a) use ($pdo, $id, $me) { try { $pdo->prepare('INSERT INTO activity_log (user_id, workspace_id, action, details) VALUES (?, ?, ?, ?)')->execute([$me['id'], $id, $a, (string)$me['email']]); } catch (Throwable $e) {} }; // سجل فريق تلك الشركة لا الشركة المفتوحة
        if (!$st->fetchColumn()) { flash('error', t('الدعوة دي مبقتش موجودة.')); redirect(url('workspaces')); }
        {
            if ($action === 'accept') {
                $rq = $pdo->prepare('SELECT role FROM workspace_users WHERE workspace_id = ? AND user_id = ?'); $rq->execute([$id, $me['id']]);
                if (!valid_role((string)$rq->fetchColumn(), $id)) { flash('error', t('دور هذه الدعوة لم يعد موجودًا. اطلب دعوة جديدة.')); redirect(url('workspaces')); }
                $pdo->prepare("UPDATE workspace_users SET status = 'active' WHERE workspace_id = ? AND user_id = ?")->execute([$id, $me['id']]);
                $wlog('invite.accept');
                setting_json_edit('ws_removed_' . $id, function (array $r) use ($me) { unset($r[(string)$me['id']]); return $r; });
                $_SESSION['ws'] = $id; user_workspaces(true); // القائمة كانت متخزنة قبل الإضافة
                flash('success', t('انضميت للشركة.'));
                redirect(url('dashboard'));
            }
            $pdo->prepare("DELETE FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'pending'")->execute([$id, $me['id']]);
            $wlog('invite.decline');
            flash('success', t('رفضت الدعوة.'));
        }
        redirect(url('workspaces'));
    }

    if ($action === 'leave') {
        $pdo->beginTransaction(); $ownN = owners_lock_count($id);
        $st = $pdo->prepare("SELECT role FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'active'");
        $st->execute([$id, $me['id']]);
        $role = $st->fetchColumn();
        if ($role === 'owner' && $ownN <= 1) {
            flash('error', t('انت صاحب الشركة الوحيد. اعمل حد تاني صاحب شركة الأول، أو احذف الشركة.'));
        } elseif ($role !== false) {
            $pdo->prepare("DELETE FROM workspace_users WHERE workspace_id = ? AND user_id = ?")->execute([$id, $me['id']]);
            try { $pdo->prepare('INSERT INTO activity_log (user_id, workspace_id, action, details) VALUES (?, ?, ?, ?)')->execute([$me['id'], $id, 'team.leave', (string)$me['email']]); } catch (Throwable $e) {}
            flash('success', t('خرجت من الشركة.'));
        }
        $pdo->commit();
        redirect(url('workspaces'));
    }

    if ($action === 'delete') {
        $st = $pdo->prepare("SELECT w.name FROM workspaces w JOIN workspace_users wu ON wu.workspace_id = w.id
            WHERE w.id = ? AND wu.user_id = ? AND wu.role = 'owner' AND wu.status = 'active'");
        $st->execute([$id, $me['id']]);
        $name = $st->fetchColumn();
        if ($name === false) {
            flash('error', t('صاحب الشركة بس هو اللي يقدر يحذفها.'));
        } elseif (trim((string)($_POST['confirm'] ?? '')) !== $name) {
            flash('error', t('عشان تحذف، اكتب اسم الشركة بالظبط زي ما هو.'));
        } else {
            require_once ROOT_DIR . '/app/ws_purge.php'; $purged = ws_purge((int)$id); // كل بيانات الشركة وملفاتها، مش صف الشركة بس
            log_activity('workspace.delete', $name);
            flash('success', t('اتحذفت "%s" من البرنامج. حساباتها ومنشوراتها في خدمة النشر زي ما هي.', $name));
        }
        redirect(url('workspaces'));
    }
}

$list = user_workspaces(true);
$invites = pending_invites();
$cur = current_workspace();
// عدد الأعضاء لكل شركة
$members = [];
if ($list) {
    $ids = array_map(function ($w) { return (int)$w['id']; }, $list);
    $st = $pdo->query("SELECT workspace_id, COUNT(*) n FROM workspace_users WHERE status = 'active' AND workspace_id IN (" . implode(',', $ids) . ") GROUP BY workspace_id");
    foreach ($st->fetchAll() as $r) $members[(int)$r['workspace_id']] = (int)$r['n'];
}

render(t('شركاتي'), 'workspaces', function () use ($list, $invites, $cur, $members) {
    $cs = countries(); $meU = current_user(); $isAdmin = is_admin(); ?>
    <?php $nOwn = 0; $nMem = 0; foreach ($list as $w0) { if ($w0['my_role'] === 'owner') $nOwn++; $nMem += $members[(int)$w0['id']] ?? 1; } ?>
    <div class="wsx-hero">
      <div><h2><?= e(t('شركاتك ومساحات العمل')) ?></h2><p><?= e(t('انتقل بين شركاتك، وتابع فرقها وحالة ربطها، وأنشئ شركة جديدة.')) ?></p></div>
      <button type="button" class="btn-primary" data-wsx-new><?= ui_icon('plus', 'w-4 h-4') ?><?= e($isAdmin ? t('شركة جديدة') : t('طلب شركة جديدة')) ?></button>
    </div>
    <div class="wsx-kpis">
      <div class="wsx-k"><b><?= count($list) ?></b><span><?= e(t('الشركات')) ?></span></div>
      <div class="wsx-k"><b><?= $nOwn ?></b><span><?= e(t('تملكها')) ?></span></div>
      <div class="wsx-k"><b><?= $nMem ?></b><span><?= e(t('أعضاء الفرق')) ?></span></div>
      <div class="wsx-k <?= $invites ? 'warn' : '' ?>"><b><?= count($invites) ?></b><span><?= e(t('دعوات معلّقة')) ?></span></div>
    </div>
    <?php if ($invites): ?>
      <div class="wsx-inv">
        <h2 class="font-bold text-ink-900 mb-3"><?= e(t('دعوات بانتظار ردّك')) ?> <span class="ms-1 rounded-full bg-amber-500 text-white text-xs px-2 py-0.5"><?= count($invites) ?></span></h2>
        <div class="space-y-2">
        <?php foreach ($invites as $inv): ?>
          <div class="flex flex-wrap items-center gap-3 rounded-xl bg-white border border-amber-100 p-3">
            <span class="w-10 h-10 rounded-xl bg-gradient-to-br from-amber-400 to-orange-500 text-white font-bold flex items-center justify-center"><?= e(mb_strtoupper(mb_substr($inv['name'], 0, 1))) ?></span>
            <div class="flex-1 min-w-[200px] text-sm">
              <b><?= e($inv['invited_by_name'] ?: t('أحد الأعضاء')) ?></b> <?= e(t('أضافك إلى شركة')) ?> <b><?= e($inv['name']) ?></b> <?= e(t('بصفة')) ?> <?= e(role_label($inv['role'])) ?>
            </div>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="accept"><input type="hidden" name="id" value="<?= (int)$inv['id'] ?>">
              <button class="btn-primary !py-1.5"><?= e(t('موافق')) ?></button></form>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="decline"><input type="hidden" name="id" value="<?= (int)$inv['id'] ?>">
              <button class="btn-ghost !py-1.5"><?= e(t('رفض')) ?></button></form>
          </div>
        <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <div>
      <div class="space-y-4">
        <?php if ($list): ?><div class="wsx-tools"><label class="wsx-q"><?= ui_icon('search', 'w-4 h-4') ?><input type="search" id="ws-q" placeholder="<?= e(t('ابحث عن شركة…')) ?>"></label>
          <div class="wsx-seg" id="ws-seg"><button type="button" class="on" data-f=""><?= e(t('الكل')) ?></button><button type="button" data-f="owner"><?= e(t('أملكها')) ?></button><button type="button" data-f="member"><?= e(t('عضو فيها')) ?></button></div></div><?php endif; ?>
        <?php if (!$list): ?>
          <div class="card p-10 text-center">
            <div class="w-14 h-14 mx-auto rounded-2xl bg-brand-50 text-brand-600 flex items-center justify-center text-2xl mb-3">🏢</div>
            <p class="font-bold text-lg text-ink-900 mb-1"><?= e(t('ليست لديك شركات بعد')) ?></p>
            <p class="text-sm text-ink-500"><?= e(t('أنشئ شركة جديدة، أو اطلب من صاحب شركة أن يرسل إليك رابط دعوة.')) ?></p><button type="button" class="btn-primary mt-4" data-wsx-new><?= ui_icon('plus', 'w-4 h-4') ?><?= e(t('شركة جديدة')) ?></button>
          </div>
        <?php endif; ?>
        <div class="wsx-grid" id="ws-list">
        <?php foreach ($list as $w): $wid = (int)$w['id']; $isCur = $cur && (int)$cur['id'] === $wid; $owner = $w['my_role'] === 'owner';
            $cc = strtoupper((string)setting('country_' . $wid, '')); $flag = isset($cs[$cc]) ? $cs[$cc]['flag'] : '';
            $linked = (bool)connector('zernio', $wid); $n = $members[$wid] ?? 1;
            $gate = ws_access_state($w); $gated = !$gate['ok'];
            $stChip = ['pending_review' => ['bg-amber-100 text-amber-800', t('قيد المراجعة')], 'rejected' => ['bg-red-100 text-red-700', t('مرفوضة')], 'suspended' => ['bg-red-100 text-red-700', t('موقوفة')], 'expired' => ['bg-orange-100 text-orange-800', t('اشتراك منتهي')], 'pending_payment' => ['bg-indigo-100 text-indigo-800', t('بانتظار الدفع')]][$gate['reason']] ?? null; ?>
          <div class="ws wsx-card <?= $isCur ? 'cur' : '' ?> <?= $gated ? 'opacity-90' : '' ?>" data-q="<?= e(mb_strtolower($w['name'])) ?>" data-r="<?= $owner ? 'owner' : 'member' ?>">
            <div class="flex items-start gap-3">
              <span class="relative w-12 h-12 shrink-0 rounded-2xl bg-gradient-to-br <?= $gated ? 'from-ink-300 to-ink-400' : 'from-brand-500 to-brand-700' ?> text-white text-lg font-bold flex items-center justify-center"><?= e(mb_strtoupper(mb_substr($w['name'], 0, 1))) ?>
                <?php if ($cc !== '' && function_exists('tnd_flag_svg')): ?><span class="wsx-fl"><?= tnd_flag_svg($cc, 'wsx-fls') ?></span><?php endif; ?></span>
              <div class="min-w-0 flex-1">
                <div class="font-bold text-ink-900 truncate"><?= e($w['name']) ?></div>
                <div class="flex flex-wrap gap-1 mt-1 text-[11px]">
                  <?php if ($stChip): ?><span class="rounded-full <?= $stChip[0] ?> px-2 py-0.5"><?= e($stChip[1]) ?></span>
                  <?php elseif ($isCur): ?><span class="rounded-full bg-brand-600 text-white px-2 py-0.5"><?= e(t('المفتوحة الآن')) ?></span><?php endif; ?>
                  <span class="rounded-full <?= $owner ? 'bg-amber-50 text-amber-700' : 'bg-ink-100 text-ink-700' ?> px-2 py-0.5"><?= e(role_label($w['my_role'])) ?></span>
                </div>
              </div>
            </div>
            <div class="grid grid-cols-2 gap-2 mt-4 text-xs">
              <div class="rounded-xl bg-ink-50 px-3 py-2"><div class="text-ink-500"><?= e(t('الفريق')) ?></div><div class="font-bold text-ink-900"><?= e(t('%s عضو', $n)) ?></div></div>
              <div class="rounded-xl px-3 py-2 <?= $linked ? 'bg-lime-50' : 'bg-red-50' ?>"><div class="text-ink-500"><?= e(t('خدمة النشر')) ?></div><div class="font-bold <?= $linked ? 'text-lime-700' : 'text-red-700' ?>"><?= e($linked ? t('مربوطة') : t('غير مربوطة')) ?></div></div>
            </div>
            <div class="flex items-center gap-2 mt-4 pt-4 border-t border-ink-100">
              <?php if ($gated): ?>
                <a class="btn-ghost !py-1.5" href="<?= e(url('ws_status', ['id' => $wid])) ?>"><?= e(t('متابعة الحالة')) ?></a>
              <?php elseif (!$isCur): ?>
                <form method="post" action="<?= e(url('switch')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $wid ?>">
                  <button class="btn-primary !py-1.5"><?= e(t('افتح')) ?></button></form>
              <?php else: ?>
                <a class="btn-ghost !py-1.5" href="<?= e(url('settings')) ?>"><?= e(t('الإعدادات')) ?></a>
                <?php if (!$linked): ?><a class="btn-primary !py-1.5" href="<?= e(url('connectors')) ?>"><?= e(t('اربطها الآن')) ?></a><?php endif; ?>
              <?php endif; ?>
              <form method="post" class="ms-auto" data-confirm="<?= e(t('هل تريد الخروج من هذه الشركة؟')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="leave"><input type="hidden" name="id" value="<?= $wid ?>">
                <button class="text-xs text-ink-500 hover:bg-ink-100 rounded-lg px-2.5 py-1.5"><?= e(t('خروج')) ?></button></form>
            </div>
            <?php if ($owner): ?>
            <details class="mt-2 group">
              <summary class="text-xs text-ink-400 hover:text-red-600 cursor-pointer list-none"><?= e(t('حذف الشركة')) ?> ⌄</summary>
              <form method="post" class="ws-del mt-2 rounded-xl bg-red-50 border border-red-200 p-3 space-y-2"><?= csrf_field() ?>
                <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $wid ?>">
                <p class="text-xs text-red-800"><?= e(t('ستُحذف الشركة من المنصة لكل الفريق، ولن تُحذف حساباتها ومنشوراتها في خدمة النشر.')) ?></p>
                <input name="confirm" data-name="<?= e($w['name']) ?>" placeholder="<?= e(t('اكتب: %s', $w['name'])) ?>" class="input !mt-0 !py-1.5 text-sm" autocomplete="off">
                <button class="w-full rounded-xl bg-red-600 hover:bg-red-700 text-white font-medium py-1.5 disabled:opacity-40 disabled:cursor-not-allowed" disabled><?= e(t('حذف نهائي')) ?></button>
              </form>
            </details>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
        </div>
      </div>

      <dialog id="wsx-dlg" class="wsx-dlg"><form method="post" class="p-6 space-y-3">
        <button type="button" class="wsx-x" data-wsx-close aria-label="<?= e(t('إغلاق')) ?>">✕</button>
        <?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="tz" data-tz><script>document.querySelectorAll('[data-tz]').forEach(function (i) { try { i.value = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) {} });</script>
        <h2 class="font-bold text-ink-900"><?= e($isAdmin ? t('شركة جديدة') : t('طلب شركة جديدة')) ?></h2>
        <?php if (!$isAdmin): ?><p class="text-xs text-ink-500"><?= e(t('تراجع إدارة المنصة الطلب قبل تفعيله، ونجمع أقل قدر ممكن من البيانات.')) ?></p><?php endif; ?>
        <label class="block"><span class="label"><?= e(t('اسم الشركة')) ?></span><input name="name" placeholder="<?= e(t('اسم الشركة')) ?>" required maxlength="120" class="input !mt-0"></label>
        <?php if (!$isAdmin): ?>
        <label class="block"><span class="label"><?= e(t('اسم المسؤول')) ?></span><input name="admin_name" value="<?= e($meU['name'] ?? '') ?>" maxlength="120" class="input !mt-0"></label>
        <label class="block"><span class="label"><?= e(t('بريد التواصل')) ?></span><input name="email" type="email" value="<?= e($meU['email'] ?? '') ?>" maxlength="160" class="input !mt-0" dir="ltr"></label>
        <label class="block"><span class="label"><?= e(t('وسيلة تواصل (واتساب/هاتف)')) ?></span><input name="contact" maxlength="120" class="input !mt-0" dir="ltr" placeholder="+20…"></label>
        <label class="block"><span class="label"><?= e(t('الدولة')) ?></span>
          <select name="country" class="input !mt-0">
            <option value=""><?= e(t('اختر الدولة')) ?></option>
            <?php foreach ($cs as $code => $cData): ?><option value="<?= e($code) ?>"><?= e(trim(($cData['flag'] ?? '') . ' ' . (lang() === 'en' ? ($cData['en'] ?? '') : ($cData['ar'] ?? $cData['en'] ?? $code)))) ?></option><?php endforeach; ?>
          </select></label>
        <label class="block"><span class="label"><?= e(t('نوع النشاط')) ?></span><input name="biz_type" maxlength="120" class="input !mt-0" placeholder="<?= e(t('مثال: تجارة تجزئة، عقارات، خدمات…')) ?>"></label>
        <?php endif; ?>
        <button class="btn-primary w-full"><?= e($isAdmin ? t('إنشاء') : t('إرسال الطلب')) ?></button>
      </form></dialog>
    </div>
    <script>
    (function () {
      var q = document.getElementById('ws-q'), seg = document.getElementById('ws-seg'), f = '';
      function run() { var s = q ? q.value.trim().toLowerCase() : ''; document.querySelectorAll('.ws').forEach(function (c) { c.style.display = (!s || c.dataset.q.indexOf(s) > -1) && (!f || c.dataset.r === f) ? '' : 'none'; }); }
      if (q) q.addEventListener('input', run);
      if (seg) seg.addEventListener('click', function (e) { var b = e.target.closest('[data-f]'); if (!b) return; f = b.dataset.f; seg.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x === b); }); run(); });
      var dl = document.getElementById('wsx-dlg');
      document.querySelectorAll('[data-wsx-new]').forEach(function (b) { b.addEventListener('click', function () { dl.showModal(); var i = dl.querySelector('[name=name]'); i && i.focus(); }); });
      dl.querySelector('[data-wsx-close]').addEventListener('click', function () { dl.close(); });
      dl.addEventListener('click', function (e) { if (e.target === dl) dl.close(); });
      if (!document.querySelector('.ws') && <?= $list ? 'false' : 'true' ?>) {}
      document.querySelectorAll('.ws-del').forEach(function (f) {
        var i = f.querySelector('[name=confirm]'), b = f.querySelector('button');
        i.addEventListener('input', function () { b.disabled = i.value.trim() !== i.dataset.name; });
        f.addEventListener('submit', function (e) { var q = <?= json_encode(t('حذف نهائي؟ لا يمكن التراجع عن ذلك.'), JSON_UNESCAPED_UNICODE) ?>; if (b.disabled || !(window.fxGate ? fxGate(e, q, { danger: true }) : confirm(q))) e.preventDefault(); });
      });
    })();
    </script>
    <?php
});
