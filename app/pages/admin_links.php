<?php
/** إدارة المنصة: الأنظمة الخارجية التي يدخل منها مستخدمو الشركات، والموافقة على كل شركة */
admin_only();
$back = url('admin_links'); $me = (int)current_user()['id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = in_str($_POST, 'action', 20); $id = (int)in_str($_POST, 'id', 12); $err = null; $ok = t('تم الحفظ.');
    if (in_array($act, ['approved', 'rejected', 'stopped'], true)) {
        $mx = trim(strtr(in_str($_POST, 'max_users', 24), array_combine(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], range(0, 9))));
        if ($mx !== '' && (!ctype_digit($mx) || strlen($mx) > 6 || (int)$mx < 1)) $err = t('اكتب حد المستخدمين رقمًا، أو اتركه فارغًا إن لم يكن هناك حد.');
        else $err = xl_decide($id, $act, $me, in_str($_POST, 'note', 300), $mx === '' ? null : (int)$mx, in_str($_POST, 'rv', 64)); $ok = $act === 'approved' ? t('تمت الموافقة، وبدأ الربط.') : ($act === 'rejected' ? t('رُفض الطلب.') : t('توقف الربط، وخرج كل من دخل منه.'));
    } elseif ($act === 'limit') { // تعديل الحد بلا إيقاف الشركة. من دخل يبقى، والحد يمنع من يأتي بعده
        $mx = trim(strtr(in_str($_POST, 'max_users', 24), array_combine(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], range(0, 9))));
        if ($mx !== '' && (!ctype_digit($mx) || strlen($mx) > 6 || (int)$mx < 1)) $err = t('اكتب حد المستخدمين رقمًا، أو اتركه فارغًا إن لم يكن هناك حد.');
        else { $st = db()->prepare("UPDATE xl_links SET max_users = ? WHERE id = ? AND status = 'approved'"); $st->execute([$mx === '' ? null : (int)$mx, $id]); $st = db()->prepare("SELECT 1 FROM xl_links WHERE id = ? AND status = 'approved'"); $st->execute([$id]); if (!$st->fetchColumn()) $err = t('تغيّرت حالة هذا الطلب. حدّث الصفحة وراجعها.'); else log_activity('xl.limit', '#' . $id . ' ' . ($mx === '' ? '-' : $mx)); }
    } elseif ($err = admin_password_error()) { // مفاتيح الأنظمة تحتاج كلمة مرور المدير
    } else {
        $st = db()->prepare('SELECT * FROM xl_systems WHERE id = ?'); $st->execute([$id]); $s = $st->fetch() ?: null; $name = in_str($_POST, 'name', 120); $home = in_str($_POST, 'home_url', 300);
        if ($id && !$s) $err = t('هذا النظام لم يعد موجودًا.');
        elseif ($act === 'save') {
            if ($name === '') $err = t('اكتب اسم النظام.'); elseif ($home !== '' && !preg_match('#^https://[^\s<>"]+$#i', $home)) $err = t('اكتب رابط النظام كاملًا، ويبدأ بـ https.');
            elseif ($s) {
                db()->prepare('UPDATE xl_systems SET name = ?, home_url = ?, active = ? WHERE id = ?')->execute([$name, $home, !empty($_POST['active']) ? 1 : 0, $id]);
                if ((int)$s['active'] && empty($_POST['active'])) xl_system_off($id);
            } else { $k = xl_new_key(); db()->prepare('INSERT INTO xl_systems (name, key_hash, home_url, created_by) VALUES (?, ?, ?, ?)')->execute([$name, hash('sha256', $k), $home, $me]); $_SESSION['xl_key'] = $k; }
            if (!$err) log_activity('xl.system', $name);
        } elseif ($act === 'rotate' && $s) { $k = xl_new_key(); db()->prepare('UPDATE xl_systems SET key_hash = ? WHERE id = ?')->execute([hash('sha256', $k), $id]); $_SESSION['xl_key'] = $k; log_activity('xl.system', $s['name']); $ok = t('صدر مفتاح جديد، وتوقف القديم.'); }
        elseif ($act === 'delete' && $s) { // نظام بلا أي شركة فقط، والشرط داخل الحذف نفسه
            $st = db()->prepare('DELETE FROM xl_systems WHERE id = ? AND NOT EXISTS (SELECT 1 FROM xl_links WHERE system_id = ?)'); $st->execute([$id, $id]);
            if (!$st->rowCount()) $err = t('لا يُحذف نظام له شركات أو طلبات. أوقفه بدل ذلك.'); else { log_activity('xl.system_delete', (string)$s['name']); $ok = t('حُذف النظام.'); }
        } else $err = t('طلب غير معروف.');
    }
    flash($err ? 'error' : 'success', $err ?: $ok); redirect($back);
}
$sys = db()->query("SELECT s.*, (SELECT COUNT(*) FROM xl_links l WHERE l.system_id = s.id AND l.status = 'approved') n, (SELECT COUNT(*) FROM xl_links l WHERE l.system_id = s.id) n_all FROM xl_systems s ORDER BY s.id")->fetchAll();
$links = db()->query("SELECT l.*, s.name sys_name, s.active sys_active, w.name ws_name, u.name by_name, u.email by_email, (SELECT COUNT(*) FROM xl_users x WHERE x.link_id = l.id AND x.status = 'on') n_users, (SELECT MAX(last_at) FROM xl_users x WHERE x.link_id = l.id) last_at FROM xl_links l JOIN xl_systems s ON s.id = l.system_id LEFT JOIN workspaces w ON w.id = l.workspace_id LEFT JOIN users u ON u.id = l.requested_by ORDER BY l.status = 'pending' DESC, l.id DESC LIMIT 2000")->fetchAll();
$key = (string)($_SESSION['xl_key'] ?? ''); unset($_SESSION['xl_key']);
render(t('دخول الشركات من أنظمتها'), 'admin_links', function () use ($sys, $links, $key) {
    $wait = array_filter($links, function ($l) { return $l['status'] === 'pending'; }); $rest = array_filter($links, function ($l) { return $l['status'] !== 'pending'; }); ?>
    <header class="ui-head"><div><h1><?= e(t('دخول الشركات من أنظمتها')) ?></h1><p><?= e(t('يفتح مستخدمو الشركة مساحتهم هنا من نظامهم بوصول كامل حسب أدوارهم. لا تعمل أي شركة قبل موافقتك.')) ?></p></div></header>
    <?php if ($key !== ''): ?><div class="card p-4 mb-5 border border-emerald-200" role="status"><b><?= e(t('مفتاح النظام. انسخه الآن، فلن يظهر مرة أخرى.')) ?></b><input class="input mt-2" dir="ltr" readonly value="<?= e($key) ?>" data-ux="select" aria-label="<?= e(t('مفتاح النظام')) ?>"></div><?php endif; ?>
    <section class="card p-5 mb-5"><h2 class="font-bold text-ink-900 mb-3"><?= e(t('طلبات بانتظار موافقتك')) ?> <span class="badge"><?= count($wait) ?></span></h2>
      <?php if (!$wait): ?><p class="text-sm text-ink-500"><?= e(t('لا طلبات الآن.')) ?></p><?php endif; ?>
      <?php foreach ($wait as $l): $r = json_decode((string)$l['request'], true) ?: []; $o = (array)($r['owner'] ?? []); $new = !$l['workspace_id']; ?>
      <form method="post" class="xl-row"><?= csrf_field() ?><input type="hidden" name="rv" value="<?= e(xl_rv($l)) ?>"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
        <div class="flex flex-wrap items-center gap-2"><b class="text-ink-900"><?= e($new ? (string)($r['name'] ?? '') : $l['ws_name']) ?></b><span class="badge"><?= e($l['sys_name']) ?></span><span class="text-xs text-ink-500"><?= e(fmt_date($l['created_at'])) ?></span></div>
        <p class="text-sm text-ink-600 mt-1"><?= e($new ? t('شركة جديدة. الموافقة تنشئ مساحتها، ومالكها:') : t('شركة موجودة. طلبها:')) ?> <?= e($new ? (string)($o['name'] ?? '') : (string)$l['by_name']) ?> <bdi dir="ltr"><?= e($new ? (string)($o['email'] ?? '') : (string)$l['by_email']) ?></bdi></p>
        <div class="grid sm:grid-cols-2 gap-3 mt-3"><label class="block"><span class="label"><?= e(t('أقصى عدد مستخدمين (اختياري)')) ?></span><input class="input" name="max_users" inputmode="numeric" maxlength="5" placeholder="<?= e(t('بلا حد')) ?>"></label>
          <label class="block"><span class="label"><?= e(t('سبب الرفض (يظهر للشركة)')) ?></span><input class="input" name="note" maxlength="300"></label></div>
        <div class="flex gap-2 mt-3"><button class="btn-primary" name="action" value="approved"><?= e(t('موافقة')) ?></button><button class="btn-ghost text-rose-700" name="action" value="rejected" data-confirm-danger data-confirm="<?= e(t('رفض هذا الطلب؟')) ?>"><?= e(t('رفض')) ?></button></div></form>
      <?php endforeach; ?></section>
    <section class="card p-5 mb-5"><h2 class="font-bold text-ink-900 mb-3"><?= e(t('الشركات')) ?></h2>
      <?php if (count($rest) > 8): ?><div class="flex flex-wrap items-center gap-2 mb-3" id="xl-f"><input type="search" class="input !w-auto grow" maxlength="80" placeholder="<?= e(t('ابحث باسم الشركة أو النظام')) ?>" aria-label="<?= e(t('ابحث باسم الشركة أو النظام')) ?>"><select class="input !w-auto" aria-label="<?= e(t('الحالة')) ?>"><option value=""><?= e(t('كل الحالات')) ?></option><option value="1"><?= e(t('تعمل')) ?></option><option value="0"><?= e(t('لا تعمل')) ?></option></select><span class="text-sm text-ink-600" role="status"><?= count($rest) ?></span></div><p id="xl-none" class="text-sm text-ink-600" hidden><?= e(t('لا نتائج مطابقة.')) ?></p><?php endif; ?>
      <?php if (count($links) >= 2000): ?><p class="text-sm text-ink-600 mb-3"><?= e(t('تظهر أحدث 2000 شركة فقط.')) ?></p><?php endif; ?>
      <?php if (!$rest): ?><p class="text-sm text-ink-500"><?= e(t('لا شركات مرتبطة بعد.')) ?></p><?php endif; ?>
      <?php foreach ($rest as $l): $r = json_decode((string)$l['request'], true) ?: []; $on = $l['status'] === 'approved'; ?>
      <div class="xl-u" data-on="<?= $on && (int)$l['sys_active'] ? 1 : 0 ?>" data-q="<?= e(($l['ws_name'] ?: (string)($r['name'] ?? '')) . ' ' . $l['sys_name']) ?>"><span class="min-w-0"><b><?= e($l['ws_name'] ?: (string)($r['name'] ?? '')) ?></b><span><?= e($l['sys_name']) ?></span></span><?= xl_status_badge($on && !(int)$l['sys_active'] ? 'stopped' : $l['status']) ?>
        <span class="xl-m"><?= e(t('المستخدمون: %s', (int)$l['n_users'] . ($l['max_users'] !== null ? ' / ' . (int)$l['max_users'] : ''))) ?></span><span class="xl-m"><?= e($l['last_at'] ? t('آخر دخول %s', fmt_date($l['last_at'])) : t('لم يدخل أحد بعد')) ?></span>
        <?php if ($on): ?><form method="post" class="xl-lim"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$l['id'] ?>"><input class="input" name="max_users" inputmode="numeric" maxlength="5" value="<?= e((string)$l['max_users']) ?>" placeholder="<?= e(t('بلا حد')) ?>" aria-label="<?= e(t('أقصى عدد مستخدمين لشركة %s', (string)$l['ws_name'])) ?>"><button class="btn-ghost" name="action" value="limit"><?= e(t('حفظ الحد')) ?></button></form><?php endif; ?>
        <form method="post"<?= $on ? ' data-confirm-danger data-confirm="' . e(t('إيقاف هذه الشركة؟ يخرج كل من دخل من نظامها فورًا.')) . '"' : '' ?>><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$l['id'] ?>"><input type="hidden" name="rv" value="<?= e(xl_rv($l)) ?>"><input type="hidden" name="max_users" value="<?= e((string)$l['max_users']) ?>"><?php if ($l['status'] !== 'cancelled'): ?><button class="btn-ghost" name="action" value="<?= $on ? 'stopped' : 'approved' ?>"><?= e($on ? t('إيقاف') : t('موافقة وتشغيل')) ?></button><?php endif; ?></form></div>
      <?php endforeach; ?></section>
    <section><h2 class="font-bold text-ink-900 mb-3"><?= e(t('الأنظمة الخارجية')) ?></h2>
      <?php foreach (array_merge($sys, [null]) as $s): $i = (int)($s['id'] ?? 0); ?>
      <details class="card p-5 mb-3 xl-sys"<?= !$s && !$sys ? ' open' : '' ?>><summary class="cursor-pointer font-bold text-ink-900"><?= e($s ? $s['name'] : t('إضافة نظام')) ?><?php if ($s): ?> <?= xl_status_badge((int)$s['active'] ? 'approved' : 'stopped') ?> <span class="text-xs text-ink-500 font-normal"><?= e(t('شركات تعمل: %s', (int)$s['n'])) ?></span><?php endif; ?></summary>
        <form method="post" class="mt-4 space-y-3"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $i ?>"><div class="grid sm:grid-cols-2 gap-3">
          <label class="block"><span class="label"><?= e(t('اسم النظام')) ?></span><input class="input" name="name" maxlength="120" required value="<?= e((string)($s['name'] ?? '')) ?>"></label>
          <label class="block"><span class="label"><?= e(t('رابط النظام (اختياري)')) ?></span><input class="input" name="home_url" dir="ltr" maxlength="300" placeholder="https://" value="<?= e((string)($s['home_url'] ?? '')) ?>"></label></div>
          <?php if ($s): ?><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="active" value="1"<?= (int)$s['active'] ? ' checked' : '' ?>> <?= e(t('مفعّل. إلغاؤه يوقف كل شركاته فورًا')) ?></label><?php endif; ?>
          <?= admin_password_field('xlp' . $i) ?>
          <div class="flex flex-wrap gap-2"><button class="btn-primary" name="action" value="save"<?= $s && (int)$s['active'] && (int)$s['n'] ? ' data-off="' . e(t('إيقاف هذا النظام؟ يخرج فورًا كل من دخل منه في %s من الشركات.', (int)$s['n'])) . '"' : '' ?>><?= e($s ? t('حفظ') : t('إضافة وإصدار المفتاح')) ?></button><?php if ($s): ?><button class="btn-ghost" name="action" value="rotate" data-confirm-danger data-confirm="<?= e(t('إصدار مفتاح جديد؟ يتوقف المفتاح القديم فورًا.')) ?>"><?= e(t('إصدار مفتاح جديد')) ?></button><?php if (!(int)$s['n_all']): ?><button class="btn-ghost text-rose-700" name="action" value="delete" data-confirm-danger data-confirm="<?= e(t('حذف النظام «%s»؟ يتوقف مفتاحه فورًا، ولا يمكن التراجع.', $s['name'])) ?>"><?= e(t('حذف')) ?></button><?php endif; ?><?php endif; ?></div></form></details>
      <?php endforeach; ?></section>
<script<?= csp_nz() ?>>
(function () { var f = document.getElementById('xl-f'); if (!f) return; var q = f.querySelector('input'), s = f.querySelector('select'), N = function (x) { return window.arNorm(x); };
  function go() { var v = N(q.value.trim()), n = 0; document.querySelectorAll('.xl-u[data-q]').forEach(function (r) { var ok = (!v || N(r.dataset.q).indexOf(v) >= 0) && (!s.value || r.dataset.on === s.value); r.style.display = ok ? '' : 'none'; if (ok) n++; }); f.querySelector('[role=status]').textContent = n; document.getElementById('xl-none').hidden = n > 0; }
  q.addEventListener('input', go); s.addEventListener('change', go); })();
/* إيقاف نظام له شركات تعمل يحتاج تأكيدًا */
if (!window.xlOff) { window.xlOff = 1; document.addEventListener('change', function (e) { var c = e.target, b = c.name === 'active' && c.closest('.xl-sys') && c.form.querySelector('[data-off]'); if (!b) return; if (c.checked) { b.removeAttribute('data-confirm'); b.removeAttribute('data-confirm-danger'); } else { b.setAttribute('data-confirm', b.dataset.off); b.setAttribute('data-confirm-danger', ''); } }); }
</script>
<?php }, ['hideTitle' => true]);
